<?php

declare(strict_types=1);

namespace App\Domain\Statistics;

use App\Domain\Statistics\Jobs\RecomputeKpiMonth;
use App\Models\User;
use App\Support\Authorization\Permission;
use App\Support\Money\Money;
use Carbon\CarbonImmutable;
use Illuminate\Auth\Access\AuthorizationException;

/**
 * Données de chaque onglet de la page « Statistiques » (fiche UI 17), assemblées une seule
 * fois pour l'écran ET l'export Excel : l'export reprend exactement les valeurs affichées.
 * La comparaison N-1 n'est faite que si l'agrégat a des lignes l'année précédente ; sinon
 * les variations restent nulles (« — vs N-1 »), jamais « +100 % ».
 */
final class StatisticsBoard
{
    public function __construct(
        private readonly Profitability $profitability,
        private readonly ActivityReport $activity,
        private readonly ChargesReport $charges,
        private readonly CustomersReport $customers,
    ) {}

    /**
     * @return array{ranking: list<VehicleProfitability>, totals: array{revenue: Money, operating: Money, estimated: Money, charges: Money, margin: Money, profitability: ?string, to_review: int, vehicles: int}, variations: array{revenue: ?string, margin: ?string}}
     */
    public function profitability(StatisticsFilter $filter, bool $compare, string $sort = 'profitability'): array
    {
        $ranking = $this->profitability->ranking($filter, in_array($sort, Profitability::SORTS, true) ? $sort : 'profitability');
        $totals = $this->profitability->totals($filter, $ranking);
        $previous = $this->previous($filter, $compare);
        $before = $previous !== null ? $this->profitability->totals($previous) : null;

        return [
            'ranking' => $ranking,
            'totals' => $totals,
            'variations' => [
                'revenue' => Ratios::variation($totals['revenue'], $before['revenue'] ?? null),
                'margin' => Ratios::variation($totals['margin'], $before['margin'] ?? null),
            ],
        ];
    }

    /**
     * @return array{summary: array<string, mixed>, variations: array{utilisation: ?string, revenue_per_available_day: ?string, average_daily_price: ?string, average_duration: ?string, immobilised_days: ?string}, agencies: list<array<string, mixed>>, previous_agencies: array<int, array<string, mixed>>, categories: list<array<string, mixed>>, seasons: list<array<string, mixed>>, reservations: array<string, mixed>, immobilisations: array<string, int>, fleet: array<string, mixed>}
     */
    public function activity(StatisticsFilter $filter, bool $compare): array
    {
        $summary = $this->activity->summary($filter);
        $previous = $this->previous($filter, $compare);
        $before = $previous !== null ? $this->activity->summary($previous) : null;
        $previousAgencies = [];

        if ($previous !== null) {
            foreach ($this->activity->byAgency($previous) as $row) {
                $previousAgencies[$row['agency']->id] = $row;
            }
        }

        return [
            'summary' => $summary,
            'variations' => [
                'utilisation' => Ratios::pointsDifference($summary['utilisation'], $before['utilisation'] ?? null),
                'revenue_per_available_day' => Ratios::variation($summary['revenue_per_available_day'], $before['revenue_per_available_day'] ?? null),
                'average_daily_price' => Ratios::variation($summary['average_daily_price'], $before['average_daily_price'] ?? null),
                'average_duration' => Ratios::pointsDifference($summary['average_duration'], $before['average_duration'] ?? null),
                'immobilised_days' => $before !== null ? (string) ($summary['immobilised_days'] - $before['immobilised_days']) : null,
            ],
            'agencies' => $this->activity->byAgency($filter),
            'previous_agencies' => $previousAgencies,
            'categories' => $this->activity->byCategory($filter),
            'seasons' => $this->activity->bySeason($filter),
            'reservations' => $this->activity->reservations($filter),
            'immobilisations' => $this->activity->immobilisationsByReason($filter),
            'fleet' => $this->activity->fleet($filter),
        ];
    }

    /**
     * @return array{total: Money, variation: ?string, natures: array<string, Money>, commitments: array{months: list<array{month: CarbonImmutable, total: Money, leasing: int, credit: int}>, remaining: Money}, leasings_ending: list<array<string, mixed>>, cost_per_km: ?Money, categories: list<array<string, mixed>>, initial_payments: list<array<string, mixed>>, initial_paid: Money, initial_spread: Money}
     */
    public function charges(StatisticsFilter $filter, bool $compare, ?CarbonImmutable $today = null): array
    {
        $natures = $this->charges->byNature($filter);
        $total = array_reduce($natures, fn (Money $sum, Money $amount): Money => $sum->plus($amount), Money::zero());
        $previous = $this->previous($filter, $compare);
        $before = $previous !== null
            ? array_reduce($this->charges->byNature($previous), fn (Money $sum, Money $amount): Money => $sum->plus($amount), Money::zero())
            : null;

        $categories = $this->charges->costPerKmAndMaintenance($filter, $today);
        $charges = Money::zero();
        $km = 0;
        foreach ($categories as $row) {
            $charges = $charges->plus($row['charges']);
            $km += $row['km'];
        }

        $payments = $this->charges->initialPayments($filter);
        $paid = Money::zero();
        $spread = Money::zero();
        foreach ($payments as $row) {
            $paid = $paid->plus($row['paid']);
            $spread = $spread->plus($row['spread'] ?? Money::zero());
        }

        return [
            'total' => $total,
            'variation' => Ratios::variation($total, $before),
            'natures' => $natures,
            'commitments' => $this->charges->commitments($filter, 12, $today),
            'leasings_ending' => $this->charges->leasingsEndingWithin($filter, 6, $today),
            'cost_per_km' => $km >= 1 ? Ratios::amountPer($charges, $km) : null,
            'categories' => $categories,
            'initial_payments' => $payments,
            'initial_paid' => $paid,
            'initial_spread' => $spread,
        ];
    }

    /**
     * @return array{customers: array{new: int, active: int, returning: int, returning_rate: ?string, individuals: int, companies: int}, variations: array{new: ?string, active: ?string}, top: list<array<string, mixed>>, unpaid: array<string, mixed>, risks: array<string, mixed>, due: array<string, int>}
     */
    public function customers(StatisticsFilter $filter, bool $compare, ?CarbonImmutable $now = null): array
    {
        $customers = $this->customers->customers($filter);
        $previous = $this->previous($filter, $compare);
        $before = $previous !== null ? $this->customers->customers($previous) : null;

        return [
            'customers' => $customers,
            'variations' => [
                'new' => Ratios::variation($customers['new'], $before['new'] ?? null),
                'active' => Ratios::variation($customers['active'], $before['active'] ?? null),
            ],
            'top' => $this->customers->topCustomers($filter),
            'unpaid' => $this->customers->unpaid($filter, $now),
            'risks' => $this->customers->depositsAndIncidents($filter),
            'due' => $this->customers->lateAndDue($filter, 30, $now),
        ];
    }

    /** « Calculé le … » : dernier calcul des lignes de l'agrégat lues par le filtre. */
    public function computedAt(StatisticsFilter $filter): ?CarbonImmutable
    {
        $latest = $filter->kpiQuery()->max('computed_at');

        return $latest !== null ? CarbonImmutable::parse((string) $latest) : null;
    }

    /**
     * « Recalculer » (D79, SA et AS) : un recalcul par mois de la période, traité par la file
     * `database` ; un seul en attente par mois (RecomputeKpiMonth est unique).
     *
     * @throws AuthorizationException
     */
    public function requestRecompute(User $user, StatisticsFilter $filter): int
    {
        if (! $user->checkPermissionTo(Permission::StatisticsView->value)) {
            throw new AuthorizationException('Le recalcul des statistiques est réservé au siège.');
        }

        $months = 0;
        for ($month = $filter->from; $month->lessThanOrEqualTo($filter->to); $month = $month->addMonthNoOverflow()) {
            RecomputeKpiMonth::dispatch($month->toDateString());
            $months++;
        }

        return $months;
    }

    /**
     * Filtre N-1, seulement si la comparaison est demandée et que l'agrégat a un historique
     * pour cette période (sinon « — »).
     */
    private function previous(StatisticsFilter $filter, bool $compare): ?StatisticsFilter
    {
        if (! $compare) {
            return null;
        }

        $previous = $filter->previousYear();

        return $previous->kpiQuery()->exists() ? $previous : null;
    }
}
