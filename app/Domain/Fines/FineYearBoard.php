<?php

declare(strict_types=1);

namespace App\Domain\Fines;

use App\Enums\FineStatus;
use App\Models\Agency;
use App\Models\Contract;
use App\Models\Fine;
use App\Settings\FleetSettings;
use App\Support\Money\Money;
use Carbon\CarbonImmutable;

/**
 * Tableau de l'année des amendes (complément « Évolutions du parc », lot C4, scénario 4), dans la
 * portée de l'utilisateur (AgencyScope : toutes les agences pour le siège, les siennes pour l'agent).
 * Amendes dont l'infraction tombe dans l'année, au total et par agence : nombre, à traiter, échéance
 * proche ou dépassée d'une amende encore à régler (délai d'alerte, Q140), montant à la charge
 * d'Aviator (prise en charge décidée, payée ou non), comme FineRegister.
 *
 * Clients récidivistes (Q148) : au moins `min_fines` amendes non annulées, rattachées à un de leurs
 * contrats, sur les `months` derniers mois, toutes années confondues. Calculés seulement si le
 * paramètre est activé et si l'appelant le demande (siège) : TODO(Q149), désactivé tant que la base
 * légale n'est pas confirmée par écrit. Simple information : rien n'est enregistré ni déclenché.
 */
final class FineYearBoard
{
    public function __construct(private readonly FleetSettings $settings) {}

    /**
     * Années proposées : de la plus ancienne infraction de la portée à l'année en cours.
     *
     * @return list<int>
     */
    public function years(?CarbonImmutable $today = null): array
    {
        $current = ($today ?? CarbonImmutable::today((string) config('app.timezone')))->year;
        $oldest = Fine::query()->min('offence_at');
        $first = $oldest === null ? $current : min($current, CarbonImmutable::parse((string) $oldest, (string) config('app.timezone'))->year);

        return array_reverse(range($first, $current));
    }

    /**
     * @return array{
     *     year: int,
     *     total: array{count: int, pending: int, due_soon: int, charged: Money},
     *     agencies: list<array{agency: string, count: int, pending: int, due_soon: int, charged: Money}>,
     *     repeat_offenders: list<array{customer: string, count: int, fines: list<string>}>|null,
     * }
     */
    public function for(int $year, bool $withRepeatOffenders = false, ?CarbonImmutable $today = null): array
    {
        $timezone = (string) config('app.timezone');
        $today = ($today ?? CarbonImmutable::today($timezone))->startOfDay();
        $limit = $today->addDays(max(0, $this->settings->fines_alert_days))->toDateString();
        $start = CarbonImmutable::create($year, 1, 1, 0, 0, 0, $timezone);

        $empty = fn (): array => ['count' => 0, 'pending' => 0, 'due_soon' => 0, 'charged' => Money::zero()];
        $total = $empty();
        $byAgency = [];

        $fines = Fine::query()
            ->where('offence_at', '>=', $start)->where('offence_at', '<', $start->addYear())
            ->get(['id', 'status', 'due_on', 'amount', 'agency_id']);

        foreach ($fines as $fine) {
            $byAgency[$fine->agency_id] ??= $empty();

            foreach ([&$total, &$byAgency[$fine->agency_id]] as &$row) {
                $row['count']++;
                $row['pending'] += $fine->status === FineStatus::Pending ? 1 : 0;
                $row['due_soon'] += $fine->status->awaitsPayment() && $fine->due_on->toDateString() <= $limit ? 1 : 0;

                if (in_array($fine->status, [FineStatus::ChargedToAviator, FineStatus::Paid], true)) {
                    $row['charged'] = $row['charged']->plus($fine->amount);
                }
            }
            unset($row);
        }

        $names = Agency::query()->whereIn('id', array_keys($byAgency))->pluck('name', 'id')->all();
        $agencies = [];
        foreach ($byAgency as $agencyId => $row) {
            $agencies[] = ['agency' => (string) ($names[$agencyId] ?? '—')] + $row;
        }
        usort($agencies, fn (array $a, array $b): int => strcmp($a['agency'], $b['agency']));

        return [
            'year' => $year,
            'total' => $total,
            'agencies' => $agencies,
            'repeat_offenders' => $withRepeatOffenders && (bool) config('aviator.fines.repeat_offenders.enabled') ? $this->repeatOffenders($today) : null,
        ];
    }

    /**
     * @return list<array{customer: string, count: int, fines: list<string>}>
     */
    private function repeatOffenders(CarbonImmutable $today): array
    {
        $minimum = max(1, (int) config('aviator.fines.repeat_offenders.min_fines'));
        $since = $today->subMonths(max(1, (int) config('aviator.fines.repeat_offenders.months')));

        $fines = Fine::query()
            ->whereNotNull('contract_id')
            ->where('status', '!=', FineStatus::Cancelled->value)
            ->where('offence_at', '>=', $since)->where('offence_at', '<', $today->addDay())
            ->orderBy('offence_at')
            ->get(['id', 'number', 'contract_id']);
        $customers = Contract::query()->withoutGlobalScopes()->with('customer')
            ->whereIn('id', $fines->pluck('contract_id')->unique()->all())
            ->get(['id', 'customer_id'])->keyBy('id');

        $grouped = [];
        foreach ($fines as $fine) {
            $contract = $customers->get($fine->contract_id);

            if ($contract === null) {
                continue;
            }

            $grouped[$contract->customer_id] ??= ['customer' => $contract->customer?->displayName() ?? '—', 'count' => 0, 'fines' => []];
            $grouped[$contract->customer_id]['count']++;
            $grouped[$contract->customer_id]['fines'][] = $fine->number;
        }

        $offenders = array_values(array_filter($grouped, fn (array $row): bool => $row['count'] >= $minimum));
        usort($offenders, fn (array $a, array $b): int => [$b['count'], $a['customer']] <=> [$a['count'], $b['customer']]);

        return $offenders;
    }
}
