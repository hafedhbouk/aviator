<?php

declare(strict_types=1);

namespace App\Domain\Statistics;

use App\Domain\Maintenance\PreventiveSchedule;
use App\Enums\FinancingMode;
use App\Enums\FinancingType;
use App\Enums\MaintenanceOrderStatus;
use App\Enums\MaintenanceType;
use App\Models\FinancingInstallment;
use App\Models\KpiMonthlyVehicle;
use App\Models\MaintenanceOrder;
use App\Models\MaintenancePlan;
use App\Models\Vehicle;
use App\Models\VehicleFinancing;
use App\Support\Money\Money;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;

/**
 * Charges et leasing (I-01 à I-05, D81, D82), onglet « Charges et leasing » des
 * statistiques. Charges lues dans l'agrégat ; engagements, leasings et entretiens lus
 * dans leurs tables, dans la portée de l'utilisateur (véhicules visibles).
 */
final class ChargesReport
{
    /** Libellés des natures de charge (I-01), dans l'ordre d'affichage. */
    public const NATURES = [
        'charge_leasing' => 'Loyers de leasing',
        'charge_credit_interest' => 'Intérêts de crédit',
        'charge_maintenance' => 'Entretiens',
        'charge_repair' => 'Réparations et pièces',
        'charge_insurance' => 'Assurance',
        'charge_road_tax' => 'Vignette',
        'charge_inspection' => 'Visite technique',
        'charge_fuel' => 'Carburant',
        'charge_uninsured_claim' => 'Sinistres non couverts',
        'charge_other' => 'Autres',
        'charge_initial_payment' => 'Apport réparti (estimation)',
        'charge_purchase' => 'Prix d\'achat réparti (estimation)',
    ];

    public function __construct(private readonly PreventiveSchedule $schedule) {}

    /**
     * Charges de la période par nature (I-01), du plus grand au plus petit montant.
     *
     * @return array<string, Money>
     */
    public function byNature(StatisticsFilter $filter): array
    {
        $totals = array_map(fn (): Money => Money::zero(), self::NATURES);

        foreach ($filter->kpiQuery()->get() as $line) {
            foreach (array_keys(self::NATURES) as $column) {
                $totals[$column] = $totals[$column]->plus($line->{$column});
            }
        }

        uasort($totals, fn (Money $a, Money $b): int => $b->compareTo($a));

        return $totals;
    }

    /**
     * Charges de chaque mois de la période, réelles et estimées.
     *
     * @return array<string, array{operating: Money, estimated: Money}> par mois AAAA-MM-01
     */
    public function byMonth(StatisticsFilter $filter): array
    {
        $months = [];
        for ($month = $filter->from; $month->lessThanOrEqualTo($filter->to); $month = $month->addMonthNoOverflow()) {
            $months[$month->toDateString()] = ['operating' => Money::zero(), 'estimated' => Money::zero()];
        }

        foreach ($filter->kpiQuery()->get() as $line) {
            $key = $line->month->toDateString();
            $months[$key]['operating'] = $months[$key]['operating']->plus(self::sum($line, KpiMonthlyVehicle::OPERATING_CHARGES));
            $months[$key]['estimated'] = $months[$key]['estimated']->plus(self::sum($line, KpiMonthlyVehicle::ESTIMATED_CHARGES));
        }

        return $months;
    }

    /**
     * Engagements de leasing et de crédit à venir (I-03) : échéances non échues des
     * financements en cours, HT, par mois d'échéance sur `$months` mois à partir du mois en
     * cours. La valeur résiduelle (levée d'option) n'y est jamais : elle n'est pas décidée.
     *
     * @return array{months: list<array{month: CarbonImmutable, total: Money, leasing: int, credit: int}>, remaining: Money}
     */
    public function commitments(StatisticsFilter $filter, int $months = 12, ?CarbonImmutable $today = null): array
    {
        $today = ($today ?? CarbonImmutable::today((string) config('app.timezone')))->startOfDay();
        $first = MonthlyVehicleKpis::monthStart($today);

        $rows = [];
        for ($i = 0; $i < $months; $i++) {
            $month = $first->addMonthsNoOverflow($i);
            $rows[$month->toDateString()] = ['month' => $month, 'total' => Money::zero(), 'leasing' => 0, 'credit' => 0];
        }

        $remaining = Money::zero();
        $installments = FinancingInstallment::query()->with('financing:id,type')
            ->where('due_date', '>', $today->toDateString())
            ->whereHas('financing', fn (Builder $financing) => $financing->whereNull('outcome')
                ->whereHas('vehicle', fn (Builder $vehicle) => self::vehicleFilter($vehicle, $filter)))
            ->get();

        foreach ($installments as $installment) {
            $remaining = $remaining->plus($installment->amount_excl_tax);
            $key = MonthlyVehicleKpis::monthStart($installment->due_date)->toDateString();

            if (isset($rows[$key])) {
                $rows[$key]['total'] = $rows[$key]['total']->plus($installment->amount_excl_tax);
                $rows[$key][$installment->financing->type === FinancingType::Credit ? 'credit' : 'leasing']++;
            }
        }

        return ['months' => array_values($rows), 'remaining' => $remaining];
    }

    /**
     * Suivi des leasings en cours (I-03) : loyers payés et restants, fin, valeur résiduelle ;
     * fins les plus proches d'abord.
     *
     * @return list<array{financing: VehicleFinancing, vehicle: Vehicle, paid: int, paid_amount: Money, remaining: int, remaining_amount: Money, ends_on: CarbonImmutable, residual: Money|null}>
     */
    public function leasings(StatisticsFilter $filter, ?CarbonImmutable $today = null): array
    {
        $today = ($today ?? CarbonImmutable::today((string) config('app.timezone')))->startOfDay();

        $financings = VehicleFinancing::query()
            ->with(['vehicle' => fn ($vehicle) => $vehicle->withoutGlobalScopes(), 'installments'])
            ->where('type', FinancingType::Leasing->value)
            ->whereNull('outcome')
            ->whereHas('vehicle', fn (Builder $vehicle) => self::vehicleFilter($vehicle, $filter))
            ->orderBy('ends_on')
            ->get();

        $rows = [];
        foreach ($financings as $financing) {
            $paid = $financing->installments->filter(fn (FinancingInstallment $installment): bool => $installment->paid_on !== null);
            $remaining = $financing->installments->filter(fn (FinancingInstallment $installment): bool => $installment->due_date->greaterThan($today));

            $rows[] = [
                'financing' => $financing,
                'vehicle' => $financing->vehicle,
                'paid' => $paid->count(),
                'paid_amount' => $paid->reduce(fn (Money $sum, FinancingInstallment $installment): Money => $sum->plus($installment->amount_excl_tax), Money::zero()),
                'remaining' => $remaining->count(),
                'remaining_amount' => $remaining->reduce(fn (Money $sum, FinancingInstallment $installment): Money => $sum->plus($installment->amount_excl_tax), Money::zero()),
                'ends_on' => $financing->ends_on,
                'residual' => $financing->residual_value_amount,
            ];
        }

        return $rows;
    }

    /**
     * Leasings en cours qui finissent dans les `$months` prochains mois (tuile).
     *
     * @return list<array{financing: VehicleFinancing, vehicle: Vehicle, paid: int, paid_amount: Money, remaining: int, remaining_amount: Money, ends_on: CarbonImmutable, residual: Money|null}>
     */
    public function leasingsEndingWithin(StatisticsFilter $filter, int $months = 6, ?CarbonImmutable $today = null): array
    {
        $today = ($today ?? CarbonImmutable::today((string) config('app.timezone')))->startOfDay();
        $limit = $today->addMonthsNoOverflow($months);

        return array_values(array_filter(
            $this->leasings($filter, $today),
            fn (array $row): bool => $row['ends_on']->greaterThanOrEqualTo($today) && $row['ends_on']->lessThanOrEqualTo($limit),
        ));
    }

    /**
     * Coût au kilomètre (I-05) et entretiens (I-04), par catégorie : charges ÷ km de la
     * période (« — » sous 1 km), entretiens préventifs terminés dans la période et leur coût,
     * intervalle moyen entre deux entretiens d'un même véhicule, en km (relevés de fin d'intervention ; maquette BO-Stats-Charges), plans en retard.
     *
     * @return list<array{category_id: int, category: string, charges: Money, km: int, cost_per_km: Money|null, maintenances: int, maintenance_cost: Money, average_interval_km: int|null, overdue: int}>
     */
    public function costPerKmAndMaintenance(StatisticsFilter $filter, ?CarbonImmutable $today = null): array
    {
        $today = ($today ?? CarbonImmutable::today((string) config('app.timezone')))->startOfDay();
        $vehicles = Vehicle::query()->with('category')->where(fn (Builder $vehicle) => self::vehicleFilter($vehicle, $filter))->get()->keyBy('id');

        $rows = [];
        $row = function (Vehicle $vehicle) use (&$rows): int {
            $rows[$vehicle->vehicle_category_id] ??= [
                'category_id' => $vehicle->vehicle_category_id,
                'category' => (string) $vehicle->category->name,
                'charges' => Money::zero(), 'km' => 0, 'cost_per_km' => null, 'maintenances' => 0, 'maintenance_cost' => Money::zero(),
                'average_interval_km' => null, 'overdue' => 0, 'intervals' => [],
            ];

            return $vehicle->vehicle_category_id;
        };

        foreach ($filter->kpiQuery()->get() as $line) {
            if (! $vehicles->has($line->vehicle_id)) {
                continue;
            }
            $key = $row($vehicles[$line->vehicle_id]);
            $rows[$key]['charges'] = $rows[$key]['charges']->plus($line->totalCharges());
            $rows[$key]['km'] += $line->km_driven;
            $rows[$key]['maintenance_cost'] = $rows[$key]['maintenance_cost']->plus($line->charge_maintenance);
        }

        // Entretiens préventifs terminés, jusqu'à la fin de la période (intervalles), comptés dans la période.
        $periodEnd = $filter->to->addMonthNoOverflow();
        $orders = MaintenanceOrder::query()
            ->whereIn('vehicle_id', $vehicles->keys())
            ->where('type', MaintenanceType::Preventive->value)
            ->where('status', MaintenanceOrderStatus::Done->value)
            ->whereNotNull('ended_at')->where('ended_at', '<', $periodEnd)
            ->orderBy('vehicle_id')->orderBy('ended_at')
            ->get(['id', 'vehicle_id', 'ended_at', 'ended_mileage'])
            ->groupBy('vehicle_id');

        foreach ($orders as $vehicleId => $vehicleOrders) {
            $key = $row($vehicles[$vehicleId]);
            $previous = null;

            foreach ($vehicleOrders as $order) {
                if ($order->ended_at->greaterThanOrEqualTo($filter->from)) {
                    $rows[$key]['maintenances']++;
                }
                if ($previous !== null && $order->ended_mileage !== null && $order->ended_mileage >= $previous) {
                    $rows[$key]['intervals'][] = $order->ended_mileage - $previous;
                }
                $previous = $order->ended_mileage ?? $previous;
            }
        }

        foreach (MaintenancePlan::query()->whereIn('vehicle_id', $vehicles->keys())->where('active', true)->get() as $plan) {
            $vehicle = $vehicles[$plan->vehicle_id];
            if ($this->schedule->for($plan, $vehicle, $today)->isOverdue()) {
                $rows[$row($vehicle)]['overdue']++;
            }
        }

        foreach ($rows as &$current) {
            $current['cost_per_km'] = $current['km'] >= 1 ? Ratios::amountPer($current['charges'], $current['km']) : null;
            $current['average_interval_km'] = $current['intervals'] !== []
                ? BigDecimal::of(array_sum($current['intervals']))->dividedBy(count($current['intervals']), 0, RoundingMode::HalfUp)->toInt()
                : null;
            unset($current['intervals']);
        }
        unset($current);

        usort($rows, fn (array $a, array $b): int => strcmp($a['category'], $b['category']));

        return $rows;
    }

    /**
     * Apports initiaux (I-02) : montant versé et part répartie sur la période. Leasing : apport
     * réparti sur ses mensualités ; achat : l'apport fait partie du prix d'achat réparti
     * (part non séparée, null).
     *
     * @return list<array{vehicle: Vehicle, paid: Money, spread: Money|null}>
     */
    public function initialPayments(StatisticsFilter $filter): array
    {
        $spread = [];
        foreach ($filter->kpiQuery()->get() as $line) {
            $spread[$line->vehicle_id] = ($spread[$line->vehicle_id] ?? Money::zero())->plus($line->charge_initial_payment);
        }

        $leasingPayments = VehicleFinancing::query()
            ->where('type', FinancingType::Leasing->value)
            ->whereNotNull('initial_payment_amount')
            ->get(['vehicle_id', 'initial_payment_amount'])
            ->groupBy('vehicle_id');

        $rows = [];
        foreach (Vehicle::query()->where(fn (Builder $vehicle) => self::vehicleFilter($vehicle, $filter))->orderBy('plate_number')->get() as $vehicle) {
            $leasing = $leasingPayments->get($vehicle->id)?->reduce(fn (Money $sum, VehicleFinancing $financing): Money => $sum->plus($financing->initial_payment_amount ?? Money::zero()), Money::zero());
            $paid = $leasing !== null && $leasing->isPositive() ? $leasing : $vehicle->initial_contribution_amount;

            if ($paid === null || ! $paid->isPositive()) {
                continue;
            }

            $rows[] = [
                'vehicle' => $vehicle,
                'paid' => $paid,
                'spread' => $vehicle->financing_mode === FinancingMode::Leasing ? ($spread[$vehicle->id] ?? Money::zero()) : null,
            ];
        }

        return $rows;
    }

    /**
     * Filtres du véhicule (agence de rattachement, catégorie, véhicule, financement).
     *
     * @param  Builder<Vehicle>  $vehicle
     * @return Builder<Vehicle>
     */
    private static function vehicleFilter(Builder $vehicle, StatisticsFilter $filter): Builder
    {
        return $vehicle
            ->when($filter->agencyId !== null, fn (Builder $query) => $query->where('agency_id', $filter->agencyId))
            ->when($filter->categoryId !== null, fn (Builder $query) => $query->where('vehicle_category_id', $filter->categoryId))
            ->when($filter->vehicleId !== null, fn (Builder $query) => $query->whereKey($filter->vehicleId))
            ->when($filter->financing !== null, fn (Builder $query) => $query->where('financing_mode', $filter->financing));
    }

    /**
     * @param  list<string>  $columns
     */
    private static function sum(KpiMonthlyVehicle $line, array $columns): Money
    {
        $total = Money::zero();
        foreach ($columns as $column) {
            $total = $total->plus($line->{$column});
        }

        return $total;
    }
}
