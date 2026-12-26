<?php

declare(strict_types=1);

namespace App\Domain\Transfers;

use App\Enums\ExpenseStatus;
use App\Enums\TransferStatus;
use App\Models\Agency;
use App\Models\Expense;
use App\Models\Transfer;
use App\Models\User;
use App\Support\Authorization\Permission;
use App\Support\Money\Money;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;

/**
 * Tableau du mois des transferts (complément « Évolutions du parc », C5f) : transferts partis
 * dans le mois (en route ou reçus), au total et par agence (départs, arrivées, kilomètres), avec
 * les frais du trajet enregistrés (C5e).
 *
 * - Kilomètres (TODO(Q157)) : relevés (arrivée − départ) d'un transfert reçu, distance prévue d'un
 *   transfert encore en route ; paramètre aviator.transfers.month_board.kilometres.
 * - Portée (TODO(Q158)) : le siège (fleet.manage) voit tous les transferts ; l'agent, ceux qui
 *   partent de ses agences ou y arrivent, comme la liste. Frais : le siège (expenses.manage, D70) ;
 *   l'agent seulement si le paramètre agent_costs est vrai, et ceux à la charge de ses agences.
 */
final class TransferMonthBoard
{
    /**
     * Mois proposés (« AAAA-MM ») : du premier départ de la portée au mois en cours.
     *
     * @return list<string>
     */
    public function months(User $viewer, ?CarbonImmutable $today = null): array
    {
        $timezone = (string) config('app.timezone');
        $current = ($today ?? CarbonImmutable::today($timezone))->startOfMonth();
        $oldest = $this->scoped($viewer)->min('departed_at');
        $month = $oldest === null ? $current : CarbonImmutable::parse((string) $oldest)->timezone($timezone)->startOfMonth();
        $months = [];

        for ($month = $month->min($current); $month <= $current; $month = $month->addMonth()) {
            $months[] = $month->format('Y-m');
        }

        return array_reverse($months);
    }

    /**
     * @return array{
     *     total: array{count: int, in_transit: int, kilometres: int, planned: int, costs: Money|null},
     *     agencies: list<array{agency: string, departures: int, arrivals: int, kilometres: int, costs: Money|null}>,
     *     shows_costs: bool,
     * }
     */
    public function for(string $month, User $viewer): array
    {
        $timezone = (string) config('app.timezone');
        $start = CarbonImmutable::createFromFormat('!Y-m', $month, $timezone);
        $actual = config('aviator.transfers.month_board.kilometres') !== 'planned';
        $siege = $viewer->can(Permission::FleetManage->value);
        $agencyIds = $siege ? null : $viewer->authorizedAgencyIds();

        $transfers = $this->scoped($viewer)
            ->whereIn('status', [TransferStatus::InTransit->value, TransferStatus::Received->value])
            ->where('departed_at', '>=', $start)->where('departed_at', '<', $start->addMonth())
            ->get();

        $costs = $this->costs($transfers->modelKeys(), $viewer, $agencyIds);
        $showsCosts = $costs !== null;
        $total = ['count' => 0, 'in_transit' => 0, 'kilometres' => 0, 'planned' => 0, 'costs' => $showsCosts ? Money::zero() : null];
        $rows = [];
        $row = fn (): array => ['departures' => 0, 'arrivals' => 0, 'kilometres' => 0, 'costs' => $showsCosts ? Money::zero() : null];

        foreach ($transfers as $transfer) {
            $received = $transfer->status === TransferStatus::Received && $transfer->arrival_mileage !== null && $transfer->departure_mileage !== null;
            $kilometres = $actual && $received ? $transfer->arrival_mileage - $transfer->departure_mileage : $transfer->distance_km;

            $total['count']++;
            $total['in_transit'] += $received ? 0 : 1;
            $total['planned'] += $actual && ! $received ? 1 : 0;
            $total['kilometres'] += $kilometres;

            foreach (['departures' => $transfer->from_agency_id, 'arrivals' => $transfer->to_agency_id] as $key => $agencyId) {
                if ($agencyIds !== null && ! in_array($agencyId, $agencyIds, true)) {
                    continue;
                }

                $rows[$agencyId] ??= $row();
                $rows[$agencyId][$key]++;
                $rows[$agencyId]['kilometres'] += $kilometres;
            }
        }

        foreach ($costs ?? [] as $agencyId => $amount) {
            $rows[$agencyId] ??= $row();
            $rows[$agencyId]['costs'] = $amount;
            $total['costs'] = $total['costs']?->plus($amount);
        }

        $names = Agency::query()->whereKey(array_keys($rows))->orderBy('name')->pluck('name', 'id');
        $agencies = [];

        foreach ($names as $id => $name) {
            $agencies[] = ['agency' => (string) $name] + $rows[(int) $id];
        }

        return ['total' => $total, 'agencies' => $agencies, 'shows_costs' => $showsCosts];
    }

    /**
     * Transferts dans la portée de l'utilisateur, comme la liste des transferts.
     *
     * @return Builder<Transfer>
     */
    private function scoped(User $viewer): Builder
    {
        $query = Transfer::query();

        if (! $viewer->can(Permission::FleetManage->value)) {
            $ids = $viewer->authorizedAgencyIds();
            $query->where(fn (Builder $query) => $query->whereIn('from_agency_id', $ids)->orWhereIn('to_agency_id', $ids));
        }

        return $query;
    }

    /**
     * Frais enregistrés des transferts, par agence de la dépense ; null si l'utilisateur ne voit
     * pas les dépenses (D70, TODO(Q158)).
     *
     * @param  list<int>  $transferIds
     * @param  list<int>|null  $agencyIds  null : toutes les agences (siège)
     * @return array<int, Money>|null
     */
    private function costs(array $transferIds, User $viewer, ?array $agencyIds): ?array
    {
        $allowed = $viewer->can(Permission::ExpensesManage->value)
            || ($agencyIds !== null && (bool) config('aviator.transfers.month_board.agent_costs'));

        if (! $allowed) {
            return null;
        }

        $costs = [];
        $expenses = Expense::query()->withoutGlobalScopes()
            ->whereIn('transfer_id', $transferIds)
            ->where('status', ExpenseStatus::Recorded->value)
            ->when($agencyIds !== null && ! $viewer->can(Permission::ExpensesManage->value), fn ($query) => $query->whereIn('agency_id', $agencyIds))
            ->get(['agency_id', 'amount_excl_tax']);

        foreach ($expenses as $expense) {
            $costs[$expense->agency_id] = ($costs[$expense->agency_id] ?? Money::zero())->plus($expense->amount_excl_tax);
        }

        return $costs;
    }
}
