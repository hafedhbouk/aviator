<?php

declare(strict_types=1);

namespace App\Domain\Fleet\Renewal;

use App\Domain\Statistics\MonthlyVehicleKpis;
use App\Domain\Statistics\Ratios;
use App\Domain\Statistics\StatisticsFilter;
use App\Domain\Statistics\VehicleProfitabilitySheet;
use App\Enums\FinancingMode;
use App\Enums\LeaseEndRecommendation;
use App\Enums\ReservationStatus;
use App\Enums\VehicleStatus;
use App\Models\KpiMonthlyVehicle;
use App\Models\Reservation;
use App\Models\Vehicle;
use App\Models\VehicleResaleEstimate;
use App\Support\Money\Money;
use Brick\Math\RoundingMode;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;

/**
 * Fiche de décision « Quand céder » d'un véhicule (avenant « Évolutions du parc », lot E8,
 * D145) : tendance sur 24 mois et par année, comparaison « garder un an ou céder
 * maintenant », aide à la décision de fin de leasing. Calculs de gestion lus dans l'agrégat
 * `kpi_monthly_vehicle` ; aucune fiscalité (cession, levée d'option : cabinet). Les
 * recommandations sont affichées, la décision reste celle de la direction.
 *
 * Projection (D145) : moyenne mensuelle des 12 derniers mois (mois en cours compris), sur les
 * seuls mois présents dans l'agrégat, ramenée à 12 mois.
 */
final class RenewalDecision
{
    /** Horizon de la comparaison et du remboursement de l'option, en mois (Q142). */
    public const HORIZON_MONTHS = 12;

    /** Années civiles du coût au kilomètre et de l'immobilisation, année en cours comprise. */
    public const TREND_YEARS = 4;

    public function __construct(private readonly VehicleProfitabilitySheet $sheet) {}

    /**
     * Tendance : marge mois par mois (24 mois, sortie de VehicleProfitabilitySheet::months),
     * coût au kilomètre et jours d'immobilisation par année civile, marge des 12 derniers mois
     * comparée aux 12 précédents.
     *
     * @return array{months: list<array{month: CarbonImmutable, revenue: Money, operating: Money, estimated: Money, margin: Money, rented_days: int, km: int}>, years: list<array{year: int, cost_per_km: ?Money, immobilised_days: int}>, last_12: ?Money, previous_12: ?Money, falling: bool}
     */
    public function trend(Vehicle $vehicle, ?CarbonImmutable $today = null): array
    {
        $today = self::day($today);
        $months = $this->sheet->months($vehicle, VehicleProfitabilitySheet::MONTHS, $today);

        $current = MonthlyVehicleKpis::monthStart($today);
        $last = self::marginBetween($months, $current->subMonthsNoOverflow(11), $current);
        $previous = self::marginBetween($months, $current->subMonthsNoOverflow(23), $current->subMonthsNoOverflow(12));

        return [
            'months' => $months,
            'years' => $this->years($vehicle, $today),
            'last_12' => $last,
            'previous_12' => $previous,
            'falling' => $last !== null && $previous !== null && $last->isLessThan($previous),
        ];
    }

    /**
     * Garder un an de plus ou céder maintenant (véhicule acheté seulement ; null sinon).
     * Garder = CA HT attendu − charges réelles attendues + revente dans 12 mois ; céder =
     * revente aujourd'hui. Charges estimées (prix d'achat réparti) exclues : déjà payées, la
     * décision ne les change pas. Sans prix de revente saisi, pas de verdict.
     *
     * @return array{months_used: int, revenue: ?Money, charges: ?Money, estimate: ?VehicleResaleEstimate, keep_total: ?Money, sell_total: ?Money, gap: ?Money, verdict: 'sell'|'keep'|'equal'|null, reservations: int}|null
     */
    public function keepOrSell(Vehicle $vehicle, ?CarbonImmutable $today = null): ?array
    {
        if ($vehicle->financing_mode === FinancingMode::Leasing || $vehicle->status === VehicleStatus::Retired) {
            return null;
        }

        $today = self::day($today);
        $projection = self::projection($this->lastTwelveMonths($vehicle, $today));
        $estimate = self::latestEstimate($vehicle);

        $keep = $sell = $gap = $verdict = null;
        if ($estimate !== null && $projection !== null) {
            $keep = $projection['revenue']->minus($projection['operating'])->plus($estimate->in_twelve_months_amount);
            $sell = $estimate->now_amount;
            $comparison = $sell->compareTo($keep);
            $verdict = $comparison > 0 ? 'sell' : ($comparison < 0 ? 'keep' : 'equal');
            $gap = $comparison >= 0 ? $sell->minus($keep) : $keep->minus($sell);
        }

        return [
            'months_used' => $projection['months'] ?? 0,
            'revenue' => $projection['revenue'] ?? null,
            'charges' => $projection['operating'] ?? null,
            'estimate' => $estimate,
            'keep_total' => $keep,
            'sell_total' => $sell,
            'gap' => $gap,
            'verdict' => $verdict,
            'reservations' => self::futureReservations($vehicle, $today),
        ];
    }

    /**
     * Fin de leasing (leasing sans issue enregistrée ; null sinon) : lever l'option ou
     * restituer. Marge attendue sur 12 mois sans loyer = projection du CA HT − charges réelles,
     * loyers de leasing rajoutés. Option recommandée si cette marge la rembourse en
     * HORIZON_MONTHS mois au plus ; restitution si elle est nulle ou négative ; sinon à examiner.
     *
     * @return array{option_on: CarbonImmutable, days: int, residual: ?Money, months_used: int, margin_without_rent: ?Money, payback_months: ?int, same_category: int, same_category_after: int, occupancy: ?string, recommendation: ?LeaseEndRecommendation}|null
     */
    public function leaseEnd(Vehicle $vehicle, ?CarbonImmutable $today = null): ?array
    {
        $leasing = FleetRenewal::openLeasing($vehicle);
        if ($leasing === null) {
            return null;
        }

        $today = self::day($today);
        $optionOn = FleetRenewal::optionDate($leasing);
        $lines = $this->lastTwelveMonths($vehicle, $today);
        $projection = self::projection($lines);
        $residual = $leasing->residual_value_amount;

        $withoutRent = $projection === null ? null : $projection['revenue']->minus($projection['operating'])->plus($projection['leasing']);
        $payback = null;
        if ($withoutRent !== null && $withoutRent->isPositive() && $residual !== null) {
            $monthly = $withoutRent->toBigDecimal()->dividedBy(self::HORIZON_MONTHS, 3, RoundingMode::HalfUp);
            $payback = $monthly->isZero() ? null : $residual->toBigDecimal()->dividedBy($monthly, 0, RoundingMode::Up)->toInt();
        }

        $recommendation = match (true) {
            $withoutRent === null => null,
            ! $withoutRent->isPositive() => LeaseEndRecommendation::Return,
            $residual !== null && $payback !== null && $payback <= self::HORIZON_MONTHS => LeaseEndRecommendation::Exercise,
            $residual === null => null,
            default => LeaseEndRecommendation::Review,
        };

        [$sameCategory, $occupancy] = $this->categoryAtAgency($vehicle, $today);

        return [
            'option_on' => $optionOn,
            'days' => (int) $today->diffInDays($optionOn, false),
            'residual' => $residual,
            'months_used' => $projection['months'] ?? 0,
            'margin_without_rent' => $withoutRent,
            'payback_months' => $payback,
            'same_category' => $sameCategory,
            'same_category_after' => max(0, $sameCategory - 1),
            'occupancy' => $occupancy,
            'recommendation' => $recommendation,
        ];
    }

    public static function latestEstimate(Vehicle $vehicle): ?VehicleResaleEstimate
    {
        return VehicleResaleEstimate::query()->where('vehicle_id', $vehicle->id)->latest('id')->first();
    }

    /**
     * @return Collection<int, KpiMonthlyVehicle>
     */
    private function lastTwelveMonths(Vehicle $vehicle, CarbonImmutable $today): Collection
    {
        return StatisticsFilter::twelveMonths($today, vehicleId: $vehicle->id)->kpiQuery()->get();
    }

    /**
     * Moyenne mensuelle des lignes, ramenée à HORIZON_MONTHS mois ; null sans ligne.
     *
     * @param  Collection<int, KpiMonthlyVehicle>  $lines
     * @return array{months: int, revenue: Money, operating: Money, leasing: Money}|null
     */
    private static function projection(Collection $lines): ?array
    {
        $count = $lines->count();
        if ($count === 0) {
            return null;
        }

        $revenue = $operating = $leasing = Money::zero();
        foreach ($lines as $line) {
            $revenue = $revenue->plus($line->revenue_excl_tax);
            $leasing = $leasing->plus($line->charge_leasing);
            foreach (KpiMonthlyVehicle::OPERATING_CHARGES as $column) {
                $operating = $operating->plus($line->{$column});
            }
        }

        $scale = fn (Money $sum): Money => Money::of($sum->toBigDecimal()->multipliedBy(self::HORIZON_MONTHS)->dividedBy($count, 3, RoundingMode::HalfUp));

        return ['months' => $count, 'revenue' => $scale($revenue), 'operating' => $scale($operating), 'leasing' => $scale($leasing)];
    }

    /**
     * Somme des marges des mois compris entre `$from` et `$to` ; null si aucun mois.
     *
     * @param  list<array{month: CarbonImmutable, margin: Money}>  $months
     */
    private static function marginBetween(array $months, CarbonImmutable $from, CarbonImmutable $to): ?Money
    {
        $sum = null;
        foreach ($months as $row) {
            if ($row['month']->betweenIncluded($from, $to)) {
                $sum = ($sum ?? Money::zero())->plus($row['margin']);
            }
        }

        return $sum;
    }

    /**
     * Coût au kilomètre (charges ÷ km, comme l'indicateur I-05) et jours d'immobilisation par
     * année civile ; année sans ligne : coût inconnu, 0 jour.
     *
     * @return list<array{year: int, cost_per_km: ?Money, immobilised_days: int}>
     */
    private function years(Vehicle $vehicle, CarbonImmutable $today): array
    {
        $first = $today->startOfYear()->subYears(self::TREND_YEARS - 1);
        $lines = (new StatisticsFilter($first, $today, vehicleId: $vehicle->id))->kpiQuery()->get();

        $years = [];
        for ($year = (int) $first->year; $year <= (int) $today->year; $year++) {
            $ofYear = $lines->filter(fn (KpiMonthlyVehicle $line): bool => (int) $line->month->year === $year);
            $charges = $ofYear->reduce(fn (Money $sum, KpiMonthlyVehicle $line): Money => $sum->plus($line->totalCharges()), Money::zero());
            $km = (int) $ofYear->sum('km_driven');

            $years[] = [
                'year' => $year,
                'cost_per_km' => $ofYear->isEmpty() || $km < 1 ? null : Ratios::amountPer($charges, $km),
                'immobilised_days' => (int) $ofYear->sum('immobilised_days'),
            ];
        }

        return $years;
    }

    /** Réservations confirmées ou en attente du véhicule qui commencent plus tard : à réaffecter avant la sortie du parc. */
    private static function futureReservations(Vehicle $vehicle, CarbonImmutable $today): int
    {
        return Reservation::query()
            ->where('vehicle_id', $vehicle->id)
            ->whereIn('status', [ReservationStatus::Pending->value, ReservationStatus::Confirmed->value])
            ->where('starts_at', '>=', $today)
            ->count();
    }

    /**
     * Véhicules au parc de la même catégorie à l'agence du véhicule, et occupation de cette
     * catégorie à l'agence sur 12 mois (jours loués ÷ jours disponibles).
     *
     * @return array{0: int, 1: ?string}
     */
    private function categoryAtAgency(Vehicle $vehicle, CarbonImmutable $today): array
    {
        $count = Vehicle::query()
            ->where('vehicle_category_id', $vehicle->vehicle_category_id)
            ->where('current_agency_id', $vehicle->current_agency_id)
            ->where('status', '<>', VehicleStatus::Retired->value)
            ->count();

        $lines = StatisticsFilter::twelveMonths($today, agencyId: $vehicle->current_agency_id, categoryId: $vehicle->vehicle_category_id)->kpiQuery()
            ->get(['rented_days', 'available_days']);

        return [$count, Ratios::percent((int) $lines->sum('rented_days'), (int) $lines->sum('available_days'))];
    }

    private static function day(?CarbonImmutable $today): CarbonImmutable
    {
        return ($today ?? CarbonImmutable::today((string) config('app.timezone')))->startOfDay();
    }
}
