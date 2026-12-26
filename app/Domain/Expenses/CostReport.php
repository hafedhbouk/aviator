<?php

declare(strict_types=1);

namespace App\Domain\Expenses;

use App\Domain\Fleet\Financing\FinancingCharges;
use App\Domain\Maintenance\Immobilisations;
use App\Enums\ExpenseNature;
use App\Enums\ExpenseStatus;
use App\Models\Expense;
use App\Models\Vehicle;
use App\Settings\StatisticsSettings;
use App\Support\Money\Money;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Carbon\CarbonImmutable;

/**
 * Rapports de coûts (G-08, BO-Depenses) sur une période de mois d'imputation, en HT (Q57) :
 * dépenses enregistrées (table `expenses`) et échéances de financement (leasing HT, crédit :
 * intérêts, scénario 15), chacune comptée une seule fois (D67, RG-17). Par nature, et par
 * véhicule avec les jours d'immobilisation (I-15, Q102). Portée de l'utilisateur.
 *
 * @phpstan-type NatureRow array{key: string, label: string, amount: Money, percent: int}
 * @phpstan-type VehicleRow array{vehicle: Vehicle, financing: Money, maintenance: Money, repairs: Money, insurance: Money, other: Money, days: string, total: Money, alert: bool}
 * @phpstan-type Report array{total: Money, natures: list<NatureRow>, vehicles: list<VehicleRow>, unassigned: Money}
 */
final class CostReport
{
    /** Lignes « par nature », dans l'ordre de la maquette. */
    public const NATURES = [
        'leasing' => 'Loyers de leasing',
        'credit' => 'Intérêts de crédit',
        'repairs' => 'Réparations',
        'insurance' => 'Assurance',
        'maintenance' => 'Entretiens',
        'incidents' => 'Sinistres non couverts',
        'other' => 'Vignette, visite, autres',
    ];

    public function __construct(
        private readonly ExpenseLedger $ledger,
        private readonly FinancingCharges $financing,
        private readonly Immobilisations $immobilisations,
    ) {}

    public static function natureGroup(ExpenseNature $nature): string
    {
        return match ($nature) {
            ExpenseNature::Repair, ExpenseNature::Parts => 'repairs',
            ExpenseNature::Insurance => 'insurance',
            ExpenseNature::Maintenance => 'maintenance',
            ExpenseNature::UncoveredIncident => 'incidents',
            ExpenseNature::RoadTax, ExpenseNature::TechnicalInspection, ExpenseNature::Fuel, ExpenseNature::Toll,
            ExpenseNature::Conveyance, ExpenseNature::Other => 'other',
        };
    }

    /**
     * @return Report
     */
    public function build(ExpensePeriod $period, ?int $agencyId = null, ?int $supplierId = null): array
    {
        $vehicles = Vehicle::query()->with('currentAgency')
            ->when($agencyId !== null, fn ($query) => $query->where('current_agency_id', $agencyId))
            ->get()->keyBy('id')->all();
        $natures = array_fill_keys(array_keys(self::NATURES), Money::zero());
        $perVehicle = [];
        $unassigned = Money::zero();

        $expenses = $this->ledger->query($period, $agencyId, $supplierId)
            ->where('status', ExpenseStatus::Recorded->value)
            ->get(['vehicle_id', 'nature', 'amount_excl_tax']);

        foreach ($expenses as $expense) {
            /** @var Expense $expense */
            $group = self::natureGroup($expense->nature);
            $natures[$group] = $natures[$group]->plus($expense->amount_excl_tax);

            if ($expense->vehicle_id === null) {
                $unassigned = $unassigned->plus($expense->amount_excl_tax);

                continue;
            }

            $perVehicle[$expense->vehicle_id][$group] = ($perVehicle[$expense->vehicle_id][$group] ?? Money::zero())->plus($expense->amount_excl_tax);
        }

        foreach ($this->financing->forMonths($period->from, $period->to, $supplierId) as $vehicleId => $charges) {
            if (! isset($vehicles[$vehicleId])) {
                continue;
            }

            $natures['leasing'] = $natures['leasing']->plus($charges['leasing']);
            $natures['credit'] = $natures['credit']->plus($charges['credit']);
            $perVehicle[$vehicleId]['financing'] = $charges['leasing']->plus($charges['credit']);
        }

        // Filtre agence : la dépense suit l'agence qui l'a saisie, le véhicule son agence
        // actuelle. Un véhicule transféré garde sa ligne pour les dépenses de l'agence
        // filtrée, pour que les lignes par véhicule restent égales aux dépenses par nature ; son
        // financement reste compté dans son agence actuelle (ajout après la boucle ci-dessus).
        $missing = array_diff(array_keys($perVehicle), array_keys($vehicles));

        if ($missing !== []) {
            $vehicles += Vehicle::query()->with('currentAgency')->whereKey($missing)->get()->keyBy('id')->all();
        }

        $total = array_reduce($natures, fn (Money $sum, Money $amount): Money => $sum->plus($amount), Money::zero());
        $days = $this->days($period, array_keys($vehicles));

        return [
            'total' => $total,
            'natures' => $this->natureRows($natures, $total),
            'vehicles' => $this->vehicleRows($vehicles, $perVehicle, $days, $period),
            'unassigned' => $unassigned,
        ];
    }

    /**
     * @param  array<string, Money>  $natures
     * @return list<NatureRow>
     */
    private function natureRows(array $natures, Money $total): array
    {
        $rows = [];

        foreach (self::NATURES as $key => $label) {
            $percent = $total->isZero() ? 0 : $natures[$key]->toBigDecimal()->multipliedBy(100)
                ->dividedBy($total->toBigDecimal(), 0, RoundingMode::HalfUp)->toInt();
            $rows[] = ['key' => $key, 'label' => $label, 'amount' => $natures[$key], 'percent' => $percent];
        }

        return $rows;
    }

    /**
     * Véhicules ayant une charge ou des jours d'immobilisation, du plus coûteux au moins coûteux.
     *
     * @param  array<int, Vehicle>  $vehicles
     * @param  array<int, array<string, Money>>  $perVehicle
     * @param  array<int, BigDecimal>  $days
     * @return list<VehicleRow>
     */
    private function vehicleRows(array $vehicles, array $perVehicle, array $days, ExpensePeriod $period): array
    {
        $threshold = app(StatisticsSettings::class)->repair_alert_threshold;
        $repairsOverYear = is_numeric($threshold) ? $this->repairsOverTwelveMonths($period) : [];
        $rows = [];

        foreach ($vehicles as $id => $vehicle) {
            $costs = $perVehicle[$id] ?? [];

            if ($costs === [] && ($days[$id] ?? BigDecimal::zero())->isZero()) {
                continue;
            }

            $repairs = ($costs['repairs'] ?? Money::zero())->plus($costs['incidents'] ?? Money::zero());
            $row = [
                'vehicle' => $vehicle,
                'financing' => $costs['financing'] ?? Money::zero(),
                'maintenance' => $costs['maintenance'] ?? Money::zero(),
                'repairs' => $repairs,
                'insurance' => $costs['insurance'] ?? Money::zero(),
                'other' => $costs['other'] ?? Money::zero(),
                'days' => (string) ($days[$id] ?? BigDecimal::zero()),
                'alert' => is_numeric($threshold) && isset($repairsOverYear[$id]) && $repairsOverYear[$id]->isGreaterThan(Money::of((string) $threshold)),
            ];
            $row['total'] = $row['financing']->plus($row['maintenance'])->plus($repairs)->plus($row['insurance'])->plus($row['other']);
            $rows[] = $row;
        }

        usort($rows, fn (array $a, array $b): int => $b['total']->compareTo($a['total']) ?: $a['vehicle']->id <=> $b['vehicle']->id);

        return $rows;
    }

    /**
     * Jours d'immobilisation de la période (jusqu'à maintenant au plus).
     *
     * @param  list<int>  $vehicleIds
     * @return array<int, BigDecimal>
     */
    private function days(ExpensePeriod $period, array $vehicleIds): array
    {
        $now = CarbonImmutable::now();
        $end = $period->to->endOfMonth()->min($now);

        if ($vehicleIds === [] || $period->from->greaterThan($now)) {
            return [];
        }

        $days = [];

        foreach ($this->immobilisations->between($period->from, $end, $vehicleIds) as $immobilisation) {
            $days[$immobilisation->vehicleId] = ($days[$immobilisation->vehicleId] ?? BigDecimal::zero())->plus($immobilisation->days);
        }

        return $days;
    }

    /**
     * Réparations des 12 mois finissant avec la période (alerte I-10, seuil paramétré, Q62).
     *
     * @return array<int, Money>
     */
    private function repairsOverTwelveMonths(ExpensePeriod $period): array
    {
        $repairs = [];
        $natures = [ExpenseNature::Repair->value, ExpenseNature::Parts->value, ExpenseNature::UncoveredIncident->value];

        foreach (Expense::query()->where('status', ExpenseStatus::Recorded->value)->whereIn('nature', $natures)->whereNotNull('vehicle_id')
            ->whereBetween('charge_month', [$period->to->subMonths(11)->toDateString(), $period->to->toDateString()])
            ->get(['vehicle_id', 'amount_excl_tax']) as $expense) {
            $repairs[(int) $expense->vehicle_id] = ($repairs[(int) $expense->vehicle_id] ?? Money::zero())->plus($expense->amount_excl_tax);
        }

        return $repairs;
    }
}
