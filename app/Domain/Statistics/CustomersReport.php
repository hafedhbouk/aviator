<?php

declare(strict_types=1);

namespace App\Domain\Statistics;

use App\Domain\Billing\LegacyReceivables\LegacyReceivableDesk;
use App\Domain\Billing\Payments\UnpaidInvoices;
use App\Domain\Crm\CustomerRevenue;
use App\Domain\Maintenance\PreventiveSchedule;
use App\Enums\ContractStatus;
use App\Enums\CustomerType;
use App\Enums\FinancingType;
use App\Enums\VehicleDocumentType;
use App\Enums\VehicleStatus;
use App\Models\Agency;
use App\Models\Contract;
use App\Models\Customer;
use App\Models\DepositMovement;
use App\Models\Incident;
use App\Models\MaintenancePlan;
use App\Models\User;
use App\Models\Vehicle;
use App\Models\VehicleDocument;
use App\Models\VehicleFinancing;
use App\Settings\PricingSettings;
use App\Support\Authorization\Permission;
use App\Support\Files\SpreadsheetWriters;
use App\Support\Money\Money;
use Carbon\CarbonImmutable;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\Builder;
use OpenSpout\Common\Entity\Row;
use OpenSpout\Writer\XLSX\Writer;

/**
 * Clients et risques (I-18 à I-22), onglet « Clients et risques » (SA et AS, D83).
 * Agrégats seulement, sauf le classement des meilleurs clients (I-19), qui affiche le nom
 * et jamais de coordonnées ; son export Excel est réservé au super admin et journalisé
 * (D13 : un fichier nominatif est un export de clients).
 */
final class CustomersReport
{
    public const TOP_COUNT = 10;

    public const BUCKETS = ['à échoir', '0-30 jours', '31-60 jours', '61-90 jours', 'plus de 90 jours'];

    public function __construct(
        private readonly CustomerRevenue $revenue,
        private readonly UnpaidInvoices $unpaid,
        private readonly PreventiveSchedule $schedule,
    ) {}

    /**
     * Clients (I-18) : nouveaux (créés dans la période), actifs (au moins un contrat parti),
     * taux de clients qui reviennent (actifs qui avaient déjà loué avant la période),
     * répartition particuliers / entreprises des actifs.
     *
     * @return array{new: int, active: int, returning: int, returning_rate: ?string, individuals: int, companies: int}
     */
    public function customers(StatisticsFilter $filter): array
    {
        $end = $filter->to->addMonthNoOverflow();
        $new = Customer::query()->withoutGlobalScopes()
            ->where('created_at', '>=', $filter->from)->where('created_at', '<', $end)
            ->when($filter->agencyId !== null, fn (Builder $query) => $query->where('origin_agency_id', $filter->agencyId))
            ->count();

        $active = self::contracts($filter)
            ->where('departed_at', '>=', $filter->from)->where('departed_at', '<', $end)
            ->distinct()->pluck('customer_id')->all();

        $returning = $active === [] ? 0 : self::contracts($filter)
            ->whereIn('customer_id', $active)
            ->where('departed_at', '<', $filter->from)
            ->distinct()->count('customer_id');

        $types = Customer::query()->withoutGlobalScopes()->whereIn('id', $active)->pluck('type');

        return [
            'new' => $new,
            'active' => count($active),
            'returning' => $returning,
            'returning_rate' => Ratios::percent($returning, count($active)),
            'individuals' => $types->filter(fn (CustomerType $type): bool => $type === CustomerType::Individual)->count(),
            'companies' => $types->filter(fn (CustomerType $type): bool => $type === CustomerType::Company)->count(),
        ];
    }

    /**
     * Meilleurs clients (I-19) : CA HT net des avoirs de la période (même règle que la fiche
     * client, CustomerRevenue) et nombre de locations parties. Nom seulement.
     *
     * @return list<array{customer_id: int, name: string, type: CustomerType, revenue: Money, rentals: int}>
     */
    public function topCustomers(StatisticsFilter $filter, int $limit = self::TOP_COUNT): array
    {
        $end = $filter->to->addMonthNoOverflow();
        $revenue = array_filter(
            $this->revenue->between($filter->from, $end, null, $filter->agencyId !== null ? [$filter->agencyId] : null),
            fn (Money $amount): bool => $amount->isPositive(),
        );

        $rentals = self::contracts($filter)
            ->where('departed_at', '>=', $filter->from)->where('departed_at', '<', $end)
            ->pluck('customer_id')->countBy()->all();

        $ids = array_keys($revenue);
        usort($ids, fn (int $a, int $b): int => $revenue[$b]->compareTo($revenue[$a]) ?: (($rentals[$b] ?? 0) <=> ($rentals[$a] ?? 0)) ?: $a <=> $b);
        $ids = array_slice($ids, 0, $limit);

        // Colonnes du nom seulement : aucune coordonnée n'est lue.
        $customers = Customer::query()->withoutGlobalScopes()->whereKey($ids)
            ->get(['id', 'type', 'first_name', 'last_name', 'company_name'])->keyBy('id');

        $rows = [];
        foreach ($ids as $id) {
            $customer = $customers->get($id);
            if ($customer === null) {
                continue;
            }
            $rows[] = ['customer_id' => $id, 'name' => $customer->displayName(), 'type' => $customer->type, 'revenue' => $revenue[$id], 'rentals' => $rentals[$id] ?? 0];
        }

        return $rows;
    }

    /**
     * Export Excel du classement nominatif (D83) : super admin seul ; un refus et chaque
     * export sont inscrits au journal des accès aux données clients.
     *
     * @return array{path: string, name: string, count: int}
     *
     * @throws AuthorizationException
     */
    public function exportTopCustomers(User $user, StatisticsFilter $filter): array
    {
        $period = ['from' => $filter->from->format('Y-m'), 'to' => $filter->to->format('Y-m'), 'agency_id' => $filter->agencyId];

        if (! $user->checkPermissionTo(Permission::StatisticsExportCustomers->value)) {
            activity('customer_access')->causedBy($user)->event('access_denied')
                ->withProperties(['ability' => 'statistics_top_customers_export', 'profile' => $user->profile()?->value])
                ->log('Accès refusé aux données clients');

            throw new AuthorizationException('L\'export nominatif des meilleurs clients est réservé au super admin.');
        }

        $rows = $this->topCustomers($filter);
        $path = (string) tempnam(sys_get_temp_dir(), 'clients');
        $writer = new Writer;
        $writer->openToFile($path);
        $writer->addRow(Row::fromValues(['Rang', 'Client', 'Type', 'CA HT (DT)', 'Locations']));
        foreach ($rows as $index => $row) {
            // Montants en texte, au millime (aucun float dans le fichier).
            $writer->addRow(Row::fromValues([$index + 1, $row['name'], $row['type']->label(), $row['revenue']->toDecimalString(), $row['rentals']]));
        }
        SpreadsheetWriters::close($writer);

        activity('customer_access')->causedBy($user)->event('top_customers_exported')
            ->withProperties(['count' => count($rows)] + $period)
            ->log('Export des meilleurs clients');

        return ['path' => $path, 'name' => 'meilleurs-clients-'.CarbonImmutable::now()->format('Y-m-d-His').'.xlsx', 'count' => count($rows)];
    }

    /**
     * Impayés par ancienneté et par agence (I-20), au jour dit. Les créances reprises de
     * l'ancien système (phase 10, D100) sont une ligne distincte (`legacy`), hors des
     * tranches et du total des factures.
     *
     * @return array{buckets: array<string, array{count: int, amount: Money}>, agencies: list<array{agency: Agency, count: int, amount: Money}>, total: Money, count: int, legacy: array{count: int, amount: Money}}
     */
    public function unpaid(StatisticsFilter $filter, ?CarbonImmutable $at = null): array
    {
        $buckets = array_fill_keys(self::BUCKETS, null);
        foreach (self::BUCKETS as $bucket) {
            $buckets[$bucket] = ['count' => 0, 'amount' => Money::zero()];
        }
        $byAgency = [];
        $total = Money::zero();
        $count = 0;

        foreach ($this->unpaid->list($at) as $row) {
            $agencyId = $row['invoice']->agency_id;
            if ($filter->agencyId !== null && $agencyId !== $filter->agencyId) {
                continue;
            }

            $buckets[$row['bucket']]['count']++;
            $buckets[$row['bucket']]['amount'] = $buckets[$row['bucket']]['amount']->plus($row['remaining']);
            $byAgency[$agencyId] ??= ['count' => 0, 'amount' => Money::zero()];
            $byAgency[$agencyId]['count']++;
            $byAgency[$agencyId]['amount'] = $byAgency[$agencyId]['amount']->plus($row['remaining']);
            $total = $total->plus($row['remaining']);
            $count++;
        }

        $agencies = [];
        foreach (Agency::query()->whereKey(array_keys($byAgency))->orderBy('code')->get() as $agency) {
            $agencies[] = ['agency' => $agency] + $byAgency[$agency->id];
        }

        $legacy = ['count' => 0, 'amount' => Money::zero()];
        foreach (app(LegacyReceivableDesk::class)->open($at) as $row) {
            if ($filter->agencyId === null || $row['receivable']->agency_id === $filter->agencyId) {
                $legacy = ['count' => $legacy['count'] + 1, 'amount' => $legacy['amount']->plus($row['remaining'])];
            }
        }

        return ['buckets' => $buckets, 'agencies' => $agencies, 'total' => $total, 'count' => $count, 'legacy' => $legacy];
    }

    /**
     * Cautions et sinistres (I-21) : retenues sur caution de la période ; sinistres survenus
     * dans la période, coût estimé, indemnisé et part non couverte (estimé − indemnisé, jamais
     * négative ; « — » tant qu'aucun montant n'est estimé).
     *
     * @return array{retentions: int, retained: Money, incidents: int, estimated: Money, indemnified: Money, uncovered: Money}
     */
    public function depositsAndIncidents(StatisticsFilter $filter): array
    {
        $end = $filter->to->addMonthNoOverflow();

        $retentions = DepositMovement::query()
            ->where('type', 'retention')
            ->where('created_at', '>=', $filter->from)->where('created_at', '<', $end)
            ->whereHas('deposit', fn (Builder $deposit) => $deposit
                ->when($filter->agencyId !== null, fn (Builder $query) => $query->where('agency_id', $filter->agencyId)))
            ->get(['id', 'deposit_id', 'amount']);

        $incidents = Incident::query()
            ->where('occurred_at', '>=', $filter->from)->where('occurred_at', '<', $end)
            ->when($filter->agencyId !== null, fn (Builder $query) => $query->where('agency_id', $filter->agencyId))
            ->when($filter->vehicleId !== null, fn (Builder $query) => $query->where('vehicle_id', $filter->vehicleId))
            ->get(['id', 'estimated_amount', 'indemnified_amount']);

        $estimated = Money::zero();
        $indemnified = Money::zero();
        $uncovered = Money::zero();
        foreach ($incidents as $incident) {
            $cost = $incident->estimated_amount ?? Money::zero();
            $paid = $incident->indemnified_amount ?? Money::zero();
            $estimated = $estimated->plus($cost);
            $indemnified = $indemnified->plus($paid);
            $gap = $cost->minus($paid);
            $uncovered = $uncovered->plus($gap->isNegative() ? Money::zero() : $gap);
        }

        return [
            'retentions' => $retentions->count(),
            'retained' => $retentions->reduce(fn (Money $sum, DepositMovement $movement): Money => $sum->plus($movement->amount), Money::zero()),
            'incidents' => $incidents->count(),
            'estimated' => $estimated,
            'indemnified' => $indemnified,
            'uncovered' => $uncovered,
        ];
    }

    /**
     * Retards et échéances (I-22) au jour dit : restitutions en retard (au-delà de la
     * tolérance), assurances et visites techniques qui expirent, entretiens en retard et
     * fins de leasing, dans les `$days` prochains jours.
     *
     * @return array{late_returns: int, insurance: int, technical_inspection: int, maintenance_overdue: int, leasing_ends: int}
     */
    public function lateAndDue(StatisticsFilter $filter, int $days = 30, ?CarbonImmutable $now = null): array
    {
        $now ??= CarbonImmutable::now();
        $today = $now->timezone((string) config('app.timezone'))->startOfDay();
        $limit = $today->addDays($days);

        $late = Contract::query()
            ->where('status', ContractStatus::Active->value)
            ->where('ends_at', '<', $now->subMinutes(max(0, app(PricingSettings::class)->late_tolerance_minutes)))
            ->when($filter->agencyId !== null, fn (Builder $query) => $query->where('agency_id', $filter->agencyId))
            ->count();

        $vehicles = Vehicle::query()
            ->where('status', '<>', VehicleStatus::Retired->value)
            ->when($filter->agencyId !== null, fn (Builder $query) => $query->where('agency_id', $filter->agencyId))
            ->when($filter->categoryId !== null, fn (Builder $query) => $query->where('vehicle_category_id', $filter->categoryId))
            ->when($filter->vehicleId !== null, fn (Builder $query) => $query->whereKey($filter->vehicleId))
            ->get()->keyBy('id');

        // Dernière échéance connue par véhicule et par type de document.
        $documents = fn (VehicleDocumentType $type): int => VehicleDocument::query()
            ->where('type', $type->value)->whereIn('vehicle_id', $vehicles->keys())->whereNotNull('valid_until')
            ->get(['vehicle_id', 'valid_until'])->groupBy('vehicle_id')
            ->map(fn ($rows) => $rows->max('valid_until'))
            ->filter(fn ($due) => $due !== null && $due->greaterThanOrEqualTo($today) && $due->lessThanOrEqualTo($limit))
            ->count();

        $overdue = MaintenancePlan::query()->whereIn('vehicle_id', $vehicles->keys())->where('active', true)->get()
            ->filter(fn (MaintenancePlan $plan): bool => $this->schedule->for($plan, $vehicles[$plan->vehicle_id], $today)->isOverdue())
            ->count();

        $leasings = VehicleFinancing::query()
            ->where('type', FinancingType::Leasing->value)->whereNull('outcome')
            ->whereIn('vehicle_id', $vehicles->keys())
            ->whereBetween('ends_on', [$today->toDateString(), $limit->toDateString()])
            ->count();

        return [
            'late_returns' => $late,
            'insurance' => $documents(VehicleDocumentType::Insurance),
            'technical_inspection' => $documents(VehicleDocumentType::TechnicalInspection),
            'maintenance_overdue' => $overdue,
            'leasing_ends' => $leasings,
        ];
    }

    /**
     * Contrats non annulés du filtre, dans la portée de l'utilisateur.
     *
     * @return Builder<Contract>
     */
    private static function contracts(StatisticsFilter $filter): Builder
    {
        return Contract::query()
            ->whereNotNull('departed_at')
            ->where('status', '<>', ContractStatus::Cancelled->value)
            ->when($filter->agencyId !== null, fn (Builder $query) => $query->where('agency_id', $filter->agencyId))
            ->when($filter->categoryId !== null, fn (Builder $query) => $query->where('vehicle_category_id', $filter->categoryId))
            ->when($filter->vehicleId !== null, fn (Builder $query) => $query->where('vehicle_id', $filter->vehicleId));
    }
}
