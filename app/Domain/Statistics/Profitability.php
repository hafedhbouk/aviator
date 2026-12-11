<?php

declare(strict_types=1);

namespace App\Domain\Statistics;

use App\Models\KpiMonthlyVehicle;
use App\Models\Vehicle;
use App\Settings\StatisticsSettings;
use App\Support\Money\Money;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Illuminate\Support\Collection;

/**
 * Rentabilité des véhicules (I-06 à I-10, D82), lue dans l'agrégat `kpi_monthly_vehicle`
 * (portée de l'utilisateur comprise). Estimation de gestion, pas un résultat comptable.
 *
 * - CA HT (I-06) : net des avoirs.
 * - Charges : réelles (dépenses, loyers HT, intérêts) et estimées (apport, prix d'achat
 *   répartis, Q19), affichées séparément ; la marge les retient toutes.
 * - Marge (I-07) = CA HT − charges.
 * - Rentabilité (I-08) = marge ÷ coût total engagé de la période (toutes les charges),
 *   en % à une décimale ; « — » sans charge.
 * - Point mort (I-09) = charges moyennes d'un mois de la période ÷ CA HT moyen par jour
 *   loué sur les 12 mois qui finissent avec la période, arrondi au jour supérieur ;
 *   « — » sans location (ou sans CA) sur ces 12 mois.
 * - À revoir (I-10) : marge des 12 derniers mois négative, ou réparations des 12 derniers
 *   mois au-delà du seuil `stats.repair_alert_threshold` (vide : critère désactivé, Q62).
 */
final class Profitability
{
    public const SORTS = ['profitability', 'margin', 'revenue'];

    /**
     * Classement des véhicules (I-08), du plus au moins rentable par défaut.
     *
     * @return list<VehicleProfitability>
     */
    public function ranking(StatisticsFilter $filter, string $sort = 'profitability'): array
    {
        $period = $this->sumsByVehicle($filter);
        $trailing = $filter->trailingTwelveMonths();
        $twelve = $trailing == $filter ? $period : $this->sumsByVehicle($trailing);
        $threshold = app(StatisticsSettings::class)->repair_alert_threshold;
        $threshold = $threshold !== null && $threshold !== '' ? Money::of($threshold) : null;

        $vehicles = Vehicle::query()->withoutGlobalScopes()->with(['agency', 'category'])
            ->whereKey(array_keys($period))->get()->keyBy('id');

        $rows = [];
        foreach ($period as $vehicleId => $sums) {
            $vehicle = $vehicles->get($vehicleId);
            if ($vehicle === null) {
                continue;
            }

            $charges = $sums['operating']->plus($sums['estimated']);
            $margin = $sums['revenue']->minus($charges);
            $last = $twelve[$vehicleId] ?? self::emptySums();
            $margin12 = $last['revenue']->minus($last['operating'])->minus($last['estimated']);

            $rows[] = new VehicleProfitability(
                vehicle: $vehicle,
                revenue: $sums['revenue'],
                operatingCharges: $sums['operating'],
                estimatedCharges: $sums['estimated'],
                charges: $charges,
                margin: $margin,
                profitability: Ratios::percent($margin, $charges),
                breakEvenDays: self::breakEvenDays($charges, $filter->months(), $last['revenue'], $last['rented_days']),
                margin12Months: $margin12,
                repairs12Months: $last['repairs'],
                negativeMargin: $margin12->isNegative(),
                repairsAboveThreshold: $threshold !== null && $last['repairs']->isGreaterThan($threshold),
            );
        }

        return self::sort($rows, $sort);
    }

    /**
     * Totaux des tuiles : CA, charges, marge, véhicules à revoir.
     *
     * @param  list<VehicleProfitability>|null  $ranking  classement déjà calculé pour le même filtre
     * @return array{revenue: Money, operating: Money, estimated: Money, charges: Money, margin: Money, profitability: ?string, to_review: int, vehicles: int}
     */
    public function totals(StatisticsFilter $filter, ?array $ranking = null): array
    {
        $ranking ??= $this->ranking($filter);
        $sum = fn (string $field): Money => array_reduce($ranking, fn (Money $total, VehicleProfitability $row): Money => $total->plus($row->{$field}), Money::zero());

        $charges = $sum('charges');
        $margin = $sum('margin');

        return [
            'revenue' => $sum('revenue'),
            'operating' => $sum('operatingCharges'),
            'estimated' => $sum('estimatedCharges'),
            'charges' => $charges,
            'margin' => $margin,
            'profitability' => Ratios::percent($margin, $charges),
            'to_review' => count(array_filter($ranking, fn (VehicleProfitability $row): bool => $row->needsReview())),
            'vehicles' => count($ranking),
        ];
    }

    /**
     * Jours de location par mois pour couvrir les charges (I-09), arrondis au jour supérieur.
     */
    public static function breakEvenDays(Money $charges, int $months, Money $revenue12, int $rentedDays12): ?int
    {
        if ($rentedDays12 <= 0 || ! $revenue12->isPositive() || $months < 1) {
            return null;
        }

        if (! $charges->isPositive()) {
            return 0;
        }

        // charges ÷ mois ÷ (CA ÷ jours) = charges × jours ÷ (mois × CA), sans arrondi intermédiaire.
        return BigDecimal::of($charges->toBigDecimal())->multipliedBy($rentedDays12)
            ->dividedBy($revenue12->toBigDecimal()->multipliedBy($months), 0, RoundingMode::Ceiling)
            ->toInt();
    }

    /**
     * @return array<int, array{revenue: Money, operating: Money, estimated: Money, repairs: Money, rented_days: int}>
     */
    private function sumsByVehicle(StatisticsFilter $filter): array
    {
        /** @var Collection<int, KpiMonthlyVehicle> $lines */
        $lines = $filter->kpiQuery()->get();
        $sums = [];

        foreach ($lines as $line) {
            $sums[$line->vehicle_id] ??= self::emptySums();
            $current = &$sums[$line->vehicle_id];
            $current['revenue'] = $current['revenue']->plus($line->revenue_excl_tax);
            $current['repairs'] = $current['repairs']->plus($line->charge_repair);
            $current['rented_days'] += $line->rented_days;

            foreach (KpiMonthlyVehicle::OPERATING_CHARGES as $column) {
                $current['operating'] = $current['operating']->plus($line->{$column});
            }
            foreach (KpiMonthlyVehicle::ESTIMATED_CHARGES as $column) {
                $current['estimated'] = $current['estimated']->plus($line->{$column});
            }
            unset($current);
        }

        return $sums;
    }

    /**
     * @return array{revenue: Money, operating: Money, estimated: Money, repairs: Money, rented_days: int}
     */
    private static function emptySums(): array
    {
        return ['revenue' => Money::zero(), 'operating' => Money::zero(), 'estimated' => Money::zero(), 'repairs' => Money::zero(), 'rented_days' => 0];
    }

    /**
     * @param  list<VehicleProfitability>  $rows
     * @return list<VehicleProfitability>
     */
    private static function sort(array $rows, string $sort): array
    {
        $key = match ($sort) {
            'margin' => fn (VehicleProfitability $row): BigDecimal => $row->margin->toBigDecimal(),
            'revenue' => fn (VehicleProfitability $row): BigDecimal => $row->revenue->toBigDecimal(),
            default => fn (VehicleProfitability $row): ?BigDecimal => $row->profitability !== null ? BigDecimal::of($row->profitability) : null,
        };

        usort($rows, function (VehicleProfitability $a, VehicleProfitability $b) use ($key): int {
            $left = $key($a);
            $right = $key($b);

            // Sans valeur (« — ») en fin de classement, puis plaque pour un ordre stable.
            if ($left === null || $right === null) {
                return [$left === null, $a->vehicle->plate_number] <=> [$right === null, $b->vehicle->plate_number];
            }

            return $right->compareTo($left) ?: strcmp((string) $a->vehicle->plate_number, (string) $b->vehicle->plate_number);
        });

        return $rows;
    }
}
