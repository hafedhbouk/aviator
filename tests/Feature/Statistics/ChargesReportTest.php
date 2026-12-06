<?php

use App\Domain\Fleet\Financing\Actions\SaveFinancing;
use App\Domain\Statistics\ChargesReport;
use App\Domain\Statistics\MonthlyVehicleKpis;
use App\Domain\Statistics\StatisticsFilter;
use App\Enums\FinancingMode;
use App\Enums\FinancingOutcome;
use App\Enums\MaintenanceOrderStatus;
use App\Enums\MaintenanceType;
use App\Models\Agency;
use App\Models\FinancingInstallment;
use App\Models\MaintenanceOrder;
use App\Models\MaintenancePlan;
use App\Models\Supplier;
use App\Models\Vehicle;
use App\Models\VehicleCategory;
use App\Models\VehicleFinancing;
use App\Support\Authorization\Role;
use App\Support\Money\Money;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;

uses(RefreshDatabase::class);

/*
 * Phase 9, lot L4 : charges et leasing (I-01 à I-05). Au 10/03/2027 :
 * - « A » (Sfax, citadine) : leasing de 8 loyers de 1 000 HT du 15/01 au 15/08/2027, deux
 *   payés, valeur résiduelle 5 000, apport 2 400 ;
 * - « B » (Sousse, SUV) : crédit de 24 mensualités dès le 01/02/2027, apport 3 000 ;
 * - « C » (Sfax, citadine) : leasing dont l'option a été levée (plus d'engagement).
 */

beforeEach(function () {
    CarbonImmutable::setTestNow('2027-01-02 09:00');
    $this->admin = withTwoFactor(userWithProfile(Role::Admin));
    $this->sfax = Agency::factory()->create(['code' => 'SFX', 'name' => 'Sfax']);
    $this->sousse = Agency::factory()->create(['code' => 'SOU', 'name' => 'Sousse']);
    $this->city = VehicleCategory::factory()->create(['name' => 'Citadine']);
    $this->suv = VehicleCategory::factory()->create(['name' => 'SUV']);

    $vehicle = fn (Agency $agency, VehicleCategory $category, string $plate, FinancingMode $mode, array $extra = []) => Vehicle::factory()->create([
        'agency_id' => $agency->id, 'vehicle_category_id' => $category->id, 'plate_number' => $plate, 'financing_mode' => $mode, 'acquired_on' => '2026-06-01', ...$extra,
    ]);
    $this->a = $vehicle($this->sfax, $this->city, '400 TU 1', FinancingMode::Leasing);
    $this->b = $vehicle($this->sousse, $this->suv, '400 TU 2', FinancingMode::Credit, ['initial_contribution_amount' => '3000.000']);
    $this->c = $vehicle($this->sfax, $this->city, '400 TU 3', FinancingMode::Leasing);

    $lessor = Supplier::query()->create(['type' => 'leasing_company', 'name' => 'Leasing fictif', 'is_active' => true]);
    $bank = Supplier::query()->create(['type' => 'bank', 'name' => 'Banque fictive', 'is_active' => true]);
    $save = app(SaveFinancing::class);
    $save->handle($this->a, null, [
        'type' => 'leasing', 'supplier_id' => $lessor->id, 'reference' => 'LS-A', 'starts_on' => '2026-12-15', 'first_due_on' => '2027-01-15',
        'ends_on' => '2027-08-15', 'monthly_amount_excl_tax' => '1 000,000', 'monthly_amount_incl_tax' => '1 190,000',
        'initial_payment_amount' => '2 400,000', 'residual_value_amount' => '5 000,000',
    ], $this->admin);
    $save->handle($this->b, null, [
        'type' => 'credit', 'supplier_id' => $bank->id, 'reference' => 'CR-B', 'starts_on' => '2027-01-01', 'first_due_on' => '2027-02-01',
        'principal_amount' => '12 000,000', 'interest_rate' => '9', 'installments_count' => '24',
    ], $this->admin);
    $settled = $save->handle($this->c, null, [
        'type' => 'leasing', 'supplier_id' => $lessor->id, 'reference' => 'LS-C', 'starts_on' => '2026-12-15', 'first_due_on' => '2027-01-15',
        'ends_on' => '2027-12-15', 'monthly_amount_excl_tax' => '800,000', 'monthly_amount_incl_tax' => '952,000',
    ], $this->admin);
    VehicleFinancing::query()->whereKey(is_object($settled) ? $settled->id : VehicleFinancing::query()->where('reference', 'LS-C')->value('id'))
        ->update(['outcome' => FinancingOutcome::OptionExercised->value, 'outcome_on' => '2027-03-01']);

    $this->leasing = VehicleFinancing::query()->where('reference', 'LS-A')->first();
    FinancingInstallment::query()->where('vehicle_financing_id', $this->leasing->id)->where('sequence', '<=', 2)->update(['paid_on' => '2027-02-20']);

    CarbonImmutable::setTestNow('2027-03-10 10:00');
    DB::table(MonthlyVehicleKpis::TABLE)->delete();
    $this->today = CarbonImmutable::parse('2027-03-10');
    $this->quarter = new StatisticsFilter(CarbonImmutable::parse('2027-01-01'), CarbonImmutable::parse('2027-03-01'));
});

afterEach(fn () => CarbonImmutable::setTestNow());

function chargesKpi(Vehicle $vehicle, string $month, array $values): void
{
    DB::table(MonthlyVehicleKpis::TABLE)->insert([
        'vehicle_id' => $vehicle->id, 'agency_id' => $vehicle->agency_id, 'vehicle_category_id' => $vehicle->vehicle_category_id,
        'month' => $month, 'is_dirty' => false, ...$values,
    ]);
}

it('additionne les charges par nature et par mois, réelles et estimées (I-01)', function () {
    chargesKpi($this->a, '2027-02-01', ['charge_leasing' => '1000.000', 'charge_repair' => '150.000', 'charge_initial_payment' => '300.000']);
    chargesKpi($this->a, '2027-03-01', ['charge_leasing' => '1000.000', 'charge_insurance' => '100.000']);
    chargesKpi($this->b, '2027-03-01', ['charge_credit_interest' => '82.500', 'charge_purchase' => '500.000']);

    $natures = app(ChargesReport::class)->byNature($this->quarter);
    expect(array_slice(array_map(fn (Money $amount) => $amount->toDecimalString(), $natures), 0, 6))->toBe([
        'charge_leasing' => '2000.000', 'charge_purchase' => '500.000', 'charge_initial_payment' => '300.000',
        'charge_repair' => '150.000', 'charge_insurance' => '100.000', 'charge_credit_interest' => '82.500',
    ])->and($natures)->toHaveCount(12);

    $months = app(ChargesReport::class)->byMonth($this->quarter);
    expect(array_keys($months))->toBe(['2027-01-01', '2027-02-01', '2027-03-01'])
        ->and($months['2027-01-01']['operating']->toDecimalString())->toBe('0.000')
        ->and($months['2027-02-01']['operating']->toDecimalString())->toBe('1150.000')
        ->and($months['2027-02-01']['estimated']->toDecimalString())->toBe('300.000')
        ->and($months['2027-03-01']['operating']->toDecimalString())->toBe('1182.500')
        ->and($months['2027-03-01']['estimated']->toDecimalString())->toBe('500.000');
});

it('compte en engagements les seules échéances non échues des financements en cours, sans levée d\'option (I-03)', function () {
    $credit = FinancingInstallment::query()->whereHas('financing', fn ($query) => $query->where('reference', 'CR-B'));
    $creditMonthly = (clone $credit)->where('due_date', '2027-04-01')->value('amount_excl_tax');
    $creditRemaining = (clone $credit)->where('due_date', '>', '2027-03-10')->get()
        ->reduce(fn (Money $sum, FinancingInstallment $installment) => $sum->plus($installment->amount_excl_tax), Money::zero());

    $commitments = app(ChargesReport::class)->commitments(new StatisticsFilter($this->today, $this->today), 12, $this->today);
    $months = collect($commitments['months'])->keyBy(fn (array $row) => $row['month']->toDateString());

    // Mars : le loyer du 15 seulement (la mensualité du 1er est échue) ; le leasing de C n'est plus compté.
    expect($months)->toHaveCount(12)
        ->and($months['2027-03-01']['total']->toDecimalString())->toBe('1000.000')
        ->and([$months['2027-03-01']['leasing'], $months['2027-03-01']['credit']])->toBe([1, 0])
        ->and($months['2027-04-01']['total']->toDecimalString())->toBe(Money::of('1000.000')->plus(Money::of((string) $creditMonthly))->toDecimalString())
        ->and([$months['2027-04-01']['leasing'], $months['2027-04-01']['credit']])->toBe([1, 1])
        ->and([$months['2027-09-01']['leasing'], $months['2027-09-01']['credit']])->toBe([0, 1]) // leasing fini en août
        ->and($commitments['remaining']->toDecimalString())->toBe(Money::of('6000.000')->plus($creditRemaining)->toDecimalString());

    // Filtre de l'agence : Sfax n'a que le leasing de A.
    $sfax = app(ChargesReport::class)->commitments(new StatisticsFilter($this->today, $this->today, agencyId: $this->sfax->id), 12, $this->today);
    expect($sfax['remaining']->toDecimalString())->toBe('6000.000');
});

it('suit les leasings en cours : payés, restants, fin et valeur résiduelle (I-03)', function () {
    $rows = app(ChargesReport::class)->leasings(new StatisticsFilter($this->today, $this->today), $this->today);

    expect($rows)->toHaveCount(1);
    $row = $rows[0];
    expect($row['vehicle']->plate_number)->toBe('400 TU 1')
        ->and([$row['paid'], $row['remaining']])->toBe([2, 6])
        ->and($row['paid_amount']->toDecimalString())->toBe('2000.000')
        ->and($row['remaining_amount']->toDecimalString())->toBe('6000.000')
        ->and($row['ends_on']->toDateString())->toBe('2027-08-15')
        ->and($row['residual']?->toDecimalString())->toBe('5000.000');

    expect(app(ChargesReport::class)->leasingsEndingWithin(new StatisticsFilter($this->today, $this->today), 6, $this->today))->toHaveCount(1)
        ->and(app(ChargesReport::class)->leasingsEndingWithin(new StatisticsFilter($this->today, $this->today), 3, $this->today))->toHaveCount(0);
});

it('calcule le coût au km et les entretiens par catégorie, « — » sans km (I-04, I-05)', function () {
    chargesKpi($this->a, '2027-03-01', ['charge_leasing' => '1000.000', 'charge_maintenance' => '300.000', 'km_driven' => 2600]);
    chargesKpi($this->b, '2027-03-01', ['charge_credit_interest' => '500.000']);

    $order = fn (Vehicle $vehicle, string $endedAt, int $mileage, MaintenanceType $type = MaintenanceType::Preventive) => MaintenanceOrder::query()->create([
        'number' => 'OI-'.str_replace([' ', ':', '-'], '', $endedAt), 'vehicle_id' => $vehicle->id, 'agency_id' => $vehicle->agency_id, 'type' => $type,
        'planned_start_at' => $endedAt, 'planned_end_at' => $endedAt, 'started_at' => $endedAt, 'ended_at' => $endedAt, 'ended_mileage' => $mileage,
        'status' => MaintenanceOrderStatus::Done, 'description' => 'Vidange',
    ]);
    $order($this->a, '2026-11-01 10:00', 20000);
    $order($this->a, '2027-01-30 10:00', 35000);
    $order($this->a, '2027-03-05 10:00', 44000);
    $order($this->a, '2027-02-10 10:00', 39000, MaintenanceType::Repair); // réparation : pas un entretien
    MaintenancePlan::query()->create(['vehicle_id' => $this->b->id, 'label' => 'Vidange', 'interval_months' => 6, 'last_done_on' => '2026-08-01', 'last_done_mileage' => 1000, 'active' => true]);
    MaintenancePlan::query()->create(['vehicle_id' => $this->a->id, 'label' => 'Vidange', 'interval_months' => 6, 'last_done_on' => '2027-03-05', 'last_done_mileage' => 1000, 'active' => true]);

    $rows = collect(app(ChargesReport::class)->costPerKmAndMaintenance($this->quarter, $this->today))->keyBy('category');

    expect($rows['Citadine']['charges']->toDecimalString())->toBe('1300.000')
        ->and($rows['Citadine']['km'])->toBe(2600)
        ->and($rows['Citadine']['cost_per_km']?->toDecimalString())->toBe('0.500')
        ->and($rows['Citadine']['maintenances'])->toBe(2)                // janvier et mars ; novembre hors période
        ->and($rows['Citadine']['maintenance_cost']->toDecimalString())->toBe('300.000')
        ->and($rows['Citadine']['average_interval_km'])->toBe(12000)     // (15 000 + 9 000) ÷ 2
        ->and($rows['Citadine']['overdue'])->toBe(0)
        ->and($rows['SUV']['cost_per_km'])->toBeNull()
        ->and($rows['SUV']['average_interval_km'])->toBeNull()
        ->and($rows['SUV']['overdue'])->toBe(1);
});

it('présente les apports versés et leur part répartie, séparée pour un leasing seulement (I-02)', function () {
    chargesKpi($this->a, '2027-02-01', ['charge_initial_payment' => '300.000']);
    chargesKpi($this->a, '2027-03-01', ['charge_initial_payment' => '300.000']);

    $rows = collect(app(ChargesReport::class)->initialPayments($this->quarter))->keyBy(fn (array $row) => $row['vehicle']->plate_number);

    expect($rows->keys()->all())->toBe(['400 TU 1', '400 TU 2'])
        ->and($rows['400 TU 1']['paid']->toDecimalString())->toBe('2400.000')
        ->and($rows['400 TU 1']['spread']?->toDecimalString())->toBe('600.000')
        ->and($rows['400 TU 2']['paid']->toDecimalString())->toBe('3000.000')
        ->and($rows['400 TU 2']['spread'])->toBeNull();
});
