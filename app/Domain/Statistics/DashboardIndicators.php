<?php

declare(strict_types=1);

namespace App\Domain\Statistics;

use App\Domain\Billing\Payments\UnpaidInvoices;
use App\Enums\VehicleStatus;
use App\Models\Agency;
use App\Models\Deposit;
use App\Models\Vehicle;
use App\Support\Money\Money;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;

/**
 * Indicateurs des tableaux de bord (BO-Dashboard-SA, -Admin, -SA-Mobile, carte « Activité
 * de l'agence » d'« Aujourd'hui ») : mêmes lecteurs que la page « Statistiques »
 * (agrégat mensuel, ActivityReport, Profitability), sur un mois choisi. Impayés et cautions
 * sont lus au jour du calcul (ce sont des soldes, pas des flux du mois). La portée par
 * agence de l'utilisateur s'applique à chaque lecture (AgencyScope).
 */
final class DashboardIndicators
{
    /** Nombre de véhicules montrés dans « Plus rentables » et « À revoir ». */
    public const PROFITABILITY_ROWS = 3;

    public function __construct(
        private readonly ActivityReport $activity,
        private readonly Profitability $profitability,
        private readonly UnpaidInvoices $unpaid,
    ) {}

    /**
     * Tuiles : CA HT, marge estimée et utilisation du mois (variation N-1 seulement si
     * l'agrégat a un historique), impayés et cautions en cours au jour du calcul.
     *
     * @return array{revenue: Money, margin: Money, utilisation: ?string, variations: array{revenue: ?string, margin: ?string, utilisation: ?string}, unpaid: Money, unpaid_count: int, unpaid_over_30: int, deposits: Money, deposits_count: int}
     */
    public function summary(StatisticsFilter $month, bool $compare, ?CarbonImmutable $today = null): array
    {
        $current = $this->monthSums($month);
        $previousFilter = $month->previousYear();
        $previous = $compare && $previousFilter->kpiQuery()->exists() ? $this->monthSums($previousFilter) : null;

        $unpaid = array_values(array_filter($this->unpaid->list($today), fn (array $row): bool => $month->agencyId === null || $row['invoice']->agency_id === $month->agencyId));
        $deposits = Deposit::query()
            ->whereRaw('amount_received > refunded_amount + retained_amount')
            ->when($month->agencyId !== null, fn (Builder $query) => $query->where('agency_id', $month->agencyId))
            ->get(['id', 'amount_received', 'refunded_amount', 'retained_amount']);

        return [
            'revenue' => $current['revenue'],
            'margin' => $current['margin'],
            'utilisation' => $current['utilisation'],
            'variations' => [
                'revenue' => Ratios::variation($current['revenue'], $previous['revenue'] ?? null),
                'margin' => Ratios::variation($current['margin'], $previous['margin'] ?? null),
                'utilisation' => Ratios::pointsDifference($current['utilisation'], $previous['utilisation'] ?? null),
            ],
            'unpaid' => array_reduce($unpaid, fn (Money $sum, array $row): Money => $sum->plus($row['remaining']), Money::zero()),
            'unpaid_count' => count($unpaid),
            'unpaid_over_30' => count(array_filter($unpaid, fn (array $row): bool => $row['days_overdue'] > 30)),
            'deposits' => $deposits->reduce(fn (Money $sum, Deposit $deposit): Money => $sum->plus($deposit->remaining()), Money::zero()),
            'deposits_count' => $deposits->count(),
        ];
    }

    /**
     * CA HT des douze mois qui finissent par le mois choisi, et des mêmes mois de l'année
     * précédente (null sans historique ou sans comparaison).
     *
     * @return list<array{month: CarbonImmutable, current: Money, previous: ?Money}>
     */
    public function monthlyRevenue(StatisticsFilter $month, bool $compare): array
    {
        $current = $month->trailingTwelveMonths();
        $previous = $current->previousYear();
        $byMonth = $this->revenueByMonth(new StatisticsFilter($previous->from, $current->to, $month->agencyId, $month->categoryId, $month->vehicleId, $month->financing));
        $history = $compare && $previous->kpiQuery()->exists();

        $rows = [];
        for ($cursor = $current->from; $cursor->lessThanOrEqualTo($current->to); $cursor = $cursor->addMonthNoOverflow()) {
            $rows[] = [
                'month' => $cursor,
                'current' => $byMonth[$cursor->toDateString()] ?? Money::zero(),
                'previous' => $history ? ($byMonth[$cursor->subYearNoOverflow()->toDateString()] ?? Money::zero()) : null,
            ];
        }

        return $rows;
    }

    /**
     * Comparaison des agences du mois (I-14) et part de chacune dans le CA du mois.
     *
     * @return list<array{agency: Agency, revenue: Money, margin: Money, utilisation: ?string, revenue_per_available_day: ?Money, contracts: int, unpaid: Money, share: ?string}>
     */
    public function agencies(StatisticsFilter $month): array
    {
        $rows = $this->activity->byAgency($month);
        $total = array_reduce($rows, fn (Money $sum, array $row): Money => $sum->plus($row['revenue']), Money::zero());

        return array_map(fn (array $row): array => [...$row, 'share' => Ratios::percent($row['revenue'], $total)], $rows);
    }

    /**
     * Parc aujourd'hui : véhicules au parc par statut (hors sortis), portée comprise.
     *
     * @return array{statuses: array<string, int>, total: int}
     */
    public function fleetToday(?int $categoryId = null, ?int $agencyId = null): array
    {
        $counts = Vehicle::query()
            ->where('status', '!=', VehicleStatus::Retired->value)
            ->when($categoryId !== null, fn (Builder $query) => $query->where('vehicle_category_id', $categoryId))
            ->when($agencyId !== null, fn (Builder $query) => $query->where('current_agency_id', $agencyId))
            ->get(['id', 'status'])
            ->countBy(fn (Vehicle $vehicle): string => $vehicle->status->value);

        $statuses = [];
        foreach (VehicleStatus::cases() as $status) {
            if ($status !== VehicleStatus::Retired) {
                $statuses[$status->value] = (int) ($counts[$status->value] ?? 0);
            }
        }

        return ['statuses' => $statuses, 'total' => array_sum($statuses)];
    }

    /**
     * Rentabilité sur les douze mois qui finissent par le mois choisi (I-08, I-10) : les plus
     * rentables (marge positive) et les véhicules à revoir, du plus au moins urgent.
     *
     * @return array{best: list<VehicleProfitability>, review: list<VehicleProfitability>}
     */
    public function profitability(StatisticsFilter $month): array
    {
        $ranking = $this->profitability->ranking($month->trailingTwelveMonths());
        $best = array_values(array_filter($ranking, fn (VehicleProfitability $row): bool => $row->margin->isPositive() && ! $row->needsReview()));
        $review = array_values(array_filter($ranking, fn (VehicleProfitability $row): bool => $row->needsReview()));
        usort($review, fn (VehicleProfitability $a, VehicleProfitability $b): int => $a->margin12Months->compareTo($b->margin12Months));

        return [
            'best' => array_slice($best, 0, self::PROFITABILITY_ROWS),
            'review' => array_slice($review, 0, self::PROFITABILITY_ROWS),
        ];
    }

    /**
     * « Activité de l'agence » du mois (carte d'« Aujourd'hui ») : CA HT, contrats,
     * utilisation, impayés de l'agence au jour du calcul.
     *
     * @return array{revenue: Money, contracts: int, utilisation: ?string, unpaid: Money}
     */
    public function agencyActivity(StatisticsFilter $month, ?CarbonImmutable $today = null): array
    {
        $summary = $this->activity->summary($month);
        $unpaid = Money::zero();
        foreach ($this->unpaid->list($today) as $row) {
            if ($month->agencyId === null || $row['invoice']->agency_id === $month->agencyId) {
                $unpaid = $unpaid->plus($row['remaining']);
            }
        }

        return [
            'revenue' => $summary['revenue'],
            'contracts' => $summary['contracts'],
            'utilisation' => $summary['utilisation'],
            'unpaid' => $unpaid,
        ];
    }

    /**
     * @return array{revenue: Money, margin: Money, utilisation: ?string}
     */
    private function monthSums(StatisticsFilter $filter): array
    {
        $revenue = Money::zero();
        $charges = Money::zero();
        $rented = 0;
        $available = 0;

        foreach ($filter->kpiQuery()->get() as $line) {
            $revenue = $revenue->plus($line->revenue_excl_tax);
            $charges = $charges->plus($line->totalCharges());
            $rented += $line->rented_days;
            $available += $line->available_days;
        }

        return ['revenue' => $revenue, 'margin' => $revenue->minus($charges), 'utilisation' => Ratios::percent($rented, $available)];
    }

    /**
     * @return array<string, Money> CA HT par mois AAAA-MM-01
     */
    private function revenueByMonth(StatisticsFilter $filter): array
    {
        $months = [];
        foreach ($filter->kpiQuery()->get(['month', 'revenue_excl_tax']) as $line) {
            $key = $line->month->toDateString();
            $months[$key] = ($months[$key] ?? Money::zero())->plus($line->revenue_excl_tax);
        }

        return $months;
    }
}
