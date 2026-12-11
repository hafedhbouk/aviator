<?php

use App\Domain\Billing\Actions\CreateCreditNote;
use App\Domain\Billing\Actions\IssueInvoice;
use App\Domain\Billing\Actions\ValidateInvoice;
use App\Domain\Expenses\Actions\RecordExpense;
use App\Domain\Fleet\Financing\Actions\SaveFinancing;
use App\Domain\Statistics\MonthlyVehicleKpis;
use App\Domain\Statistics\Profitability;
use App\Domain\Statistics\StatisticsFilter;
use App\Domain\Statistics\VehicleProfitability;
use App\Enums\ContractStatus;
use App\Enums\ExpenseStatus;
use App\Enums\FinancingMode;
use App\Enums\InvoiceLineNature;
use App\Enums\InvoiceType;
use App\Models\Agency;
use App\Models\Company;
use App\Models\Contract;
use App\Models\Customer;
use App\Models\Expense;
use App\Models\FinancingInstallment;
use App\Models\Invoice;
use App\Models\InvoiceLine;
use App\Models\Supplier;
use App\Models\TaxCode;
use App\Models\Vehicle;
use App\Models\VehicleCategory;
use App\Settings\StatisticsSettings;
use App\Support\Authorization\Role;
use App\Support\Money\Money;
use Carbon\CarbonImmutable;
use Database\Seeders\FiscalReferenceSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;

uses(RefreshDatabase::class);

/*
 * Phase 9, lot L3 : rentabilité (I-06 à I-10, D82) et scénario 16. Les lignes de l'agrégat
 * sont posées à la main pour les formules ; le scénario 16 part des documents.
 */

beforeEach(function () {
    CarbonImmutable::setTestNow('2027-04-02 10:00');
    $this->admin = withTwoFactor(userWithProfile(Role::Admin));
    $this->sfax = Agency::factory()->create(['code' => 'SFX', 'name' => 'Sfax']);
    $this->sousse = Agency::factory()->create(['code' => 'SOU', 'name' => 'Sousse']);
    $this->city = VehicleCategory::factory()->create();
    $this->suv = VehicleCategory::factory()->create();
});

afterEach(fn () => CarbonImmutable::setTestNow());

function rentaVehicle(Agency $agency, VehicleCategory $category, string $plate, FinancingMode $mode = FinancingMode::Leasing): Vehicle
{
    return Vehicle::factory()->create([
        'agency_id' => $agency->id, 'vehicle_category_id' => $category->id, 'plate_number' => $plate, 'financing_mode' => $mode, 'acquired_on' => '2025-01-01',
    ]);
}

/**
 * Une ligne d'agrégat posée à la main.
 *
 * @param  array<string, mixed>  $values
 */
function rentaKpi(Vehicle $vehicle, string $month, array $values): void
{
    DB::table(MonthlyVehicleKpis::TABLE)->updateOrInsert(
        ['vehicle_id' => $vehicle->id, 'month' => $month],
        ['agency_id' => $vehicle->agency_id, 'vehicle_category_id' => $vehicle->vehicle_category_id, 'is_dirty' => false, ...$values],
    );
}

/**
 * @param  list<VehicleProfitability>  $rows
 * @return array<string, VehicleProfitability>
 */
function rentaByPlate(array $rows): array
{
    return collect($rows)->keyBy(fn (VehicleProfitability $row) => $row->vehicle->plate_number)->all();
}

it('calcule CA, charges, marge, rentabilité et classe les véhicules', function () {
    $a = rentaVehicle($this->sfax, $this->city, '100 TU 1');
    $b = rentaVehicle($this->sfax, $this->suv, '100 TU 2');
    $c = rentaVehicle($this->sousse, $this->city, '100 TU 3');
    DB::table(MonthlyVehicleKpis::TABLE)->delete();

    rentaKpi($a, '2027-03-01', ['revenue_excl_tax' => '3000.000', 'charge_leasing' => '1000.000', 'charge_repair' => '200.000', 'charge_initial_payment' => '100.000', 'rented_days' => 20]);
    rentaKpi($b, '2027-03-01', ['revenue_excl_tax' => '1000.000', 'charge_leasing' => '1200.000', 'rented_days' => 8]);
    rentaKpi($c, '2027-03-01', ['revenue_excl_tax' => '2000.000', 'charge_purchase' => '1000.000', 'rented_days' => 15]);

    $filter = new StatisticsFilter(CarbonImmutable::parse('2027-03-01'), CarbonImmutable::parse('2027-03-01'));
    $ranking = app(Profitability::class)->ranking($filter);

    expect(array_map(fn ($row) => $row->vehicle->plate_number, $ranking))->toBe(['100 TU 1', '100 TU 3', '100 TU 2']);

    $first = $ranking[0];
    expect($first->revenue->toDecimalString())->toBe('3000.000')
        ->and($first->operatingCharges->toDecimalString())->toBe('1200.000')
        ->and($first->estimatedCharges->toDecimalString())->toBe('100.000')
        ->and($first->charges->toDecimalString())->toBe('1300.000')
        ->and($first->margin->toDecimalString())->toBe('1700.000')
        ->and($first->profitability)->toBe('130.8')               // 1 700 ÷ 1 300
        ->and($first->breakEvenDays)->toBe(9);                    // 1 300 ÷ (3 000 ÷ 20) = 8,67 → 9

    expect($ranking[2]->margin->toDecimalString())->toBe('-200.000')
        ->and($ranking[2]->profitability)->toBe('-16.7')
        ->and($ranking[2]->negativeMargin)->toBeTrue()
        ->and($ranking[2]->needsReview())->toBeTrue();

    expect(array_map(fn ($row) => $row->vehicle->plate_number, app(Profitability::class)->ranking($filter, 'revenue')))->toBe(['100 TU 1', '100 TU 3', '100 TU 2']);

    $totals = app(Profitability::class)->totals($filter);
    expect($totals['revenue']->toDecimalString())->toBe('6000.000')
        ->and($totals['charges']->toDecimalString())->toBe('3500.000')
        ->and($totals['estimated']->toDecimalString())->toBe('1100.000')
        ->and($totals['margin']->toDecimalString())->toBe('2500.000')
        ->and($totals['profitability'])->toBe('71.4')
        ->and($totals['to_review'])->toBe(1)
        ->and($totals['vehicles'])->toBe(3);
});

it('calcule le point mort sur 12 mois, et « — » sans location', function () {
    $a = rentaVehicle($this->sfax, $this->city, '200 TU 1');
    $idle = rentaVehicle($this->sfax, $this->city, '200 TU 2');
    DB::table(MonthlyVehicleKpis::TABLE)->delete();

    // 12 mois : 6 000 de CA pour 40 jours loués, soit 150 par jour loué.
    rentaKpi($a, '2026-06-01', ['revenue_excl_tax' => '3000.000', 'rented_days' => 20]);
    rentaKpi($a, '2027-02-01', ['revenue_excl_tax' => '3000.000', 'rented_days' => 20, 'charge_leasing' => '1000.000']);
    rentaKpi($a, '2027-03-01', ['charge_leasing' => '1000.000']);
    rentaKpi($idle, '2027-03-01', ['charge_leasing' => '900.000']);

    $march = new StatisticsFilter(CarbonImmutable::parse('2027-03-01'), CarbonImmutable::parse('2027-03-01'));
    $rows = rentaByPlate(app(Profitability::class)->ranking($march));

    expect($rows['200 TU 1']->breakEvenDays)->toBe(7)   // 1 000 ÷ 150 = 6,67 → 7
        ->and($rows['200 TU 1']->profitability)->toBe('-100.0')
        ->and($rows['200 TU 2']->breakEvenDays)->toBeNull()
        ->and(Profitability::breakEvenDays(Money::zero(), 1, Money::of('100.000'), 2))->toBe(0);

    // Sur deux mois : charges moyennes (2 000 ÷ 2 mois) ÷ 150.
    $twoMonths = new StatisticsFilter(CarbonImmutable::parse('2027-02-01'), CarbonImmutable::parse('2027-03-01'));
    expect(rentaByPlate(app(Profitability::class)->ranking($twoMonths))['200 TU 1']->breakEvenDays)->toBe(7);
});

it('désactive l\'alerte des réparations sans seuil, et l\'applique sur 12 mois avec un seuil (Q62)', function () {
    $a = rentaVehicle($this->sfax, $this->city, '300 TU 1');
    DB::table(MonthlyVehicleKpis::TABLE)->delete();
    rentaKpi($a, '2026-05-01', ['revenue_excl_tax' => '9000.000', 'charge_repair' => '400.000']);
    rentaKpi($a, '2027-03-01', ['revenue_excl_tax' => '1000.000', 'charge_repair' => '300.000']);
    rentaKpi($a, '2026-03-01', ['charge_repair' => '5000.000']); // hors des 12 mois

    $march = new StatisticsFilter(CarbonImmutable::parse('2027-03-01'), CarbonImmutable::parse('2027-03-01'));
    $row = app(Profitability::class)->ranking($march)[0];
    expect($row->repairs12Months->toDecimalString())->toBe('700.000')
        ->and($row->repairsAboveThreshold)->toBeFalse()
        ->and($row->needsReview())->toBeFalse();

    $settings = app(StatisticsSettings::class);
    $settings->repair_alert_threshold = '650.000';
    $settings->save();

    $row = app(Profitability::class)->ranking($march)[0];
    expect($row->repairsAboveThreshold)->toBeTrue()
        ->and($row->negativeMargin)->toBeFalse()
        ->and($row->needsReview())->toBeTrue();
});

it('applique les filtres et la portée de l\'agence', function () {
    $a = rentaVehicle($this->sfax, $this->city, '400 TU 1');
    $b = rentaVehicle($this->sfax, $this->suv, '400 TU 2', FinancingMode::Cash);
    $c = rentaVehicle($this->sousse, $this->city, '400 TU 3');
    DB::table(MonthlyVehicleKpis::TABLE)->delete();
    foreach ([$a, $b, $c] as $vehicle) {
        rentaKpi($vehicle, '2027-03-01', ['revenue_excl_tax' => '100.000']);
        rentaKpi($vehicle, '2026-03-01', ['revenue_excl_tax' => '50.000']);
    }

    $plates = fn (StatisticsFilter $filter) => collect(app(Profitability::class)->ranking($filter))->map(fn ($row) => $row->vehicle->plate_number)->sort()->values()->all();
    $march = CarbonImmutable::parse('2027-03-01');

    expect($plates(new StatisticsFilter($march, $march, agencyId: $this->sfax->id)))->toBe(['400 TU 1', '400 TU 2'])
        ->and($plates(new StatisticsFilter($march, $march, categoryId: $this->city->id)))->toBe(['400 TU 1', '400 TU 3'])
        ->and($plates(new StatisticsFilter($march, $march, vehicleId: $b->id)))->toBe(['400 TU 2'])
        ->and($plates(new StatisticsFilter($march, $march, financing: FinancingMode::Cash)))->toBe(['400 TU 2']);

    $previous = (new StatisticsFilter($march, $march))->previousYear();
    expect($previous->from->toDateString())->toBe('2026-03-01')
        ->and(app(Profitability::class)->totals($previous)['revenue']->toDecimalString())->toBe('150.000');

    $this->actingAs(userWithProfile(Role::AgencyUser, ['agency_id' => $this->sousse->id]));
    expect($plates(new StatisticsFilter($march, $march)))->toBe(['400 TU 3']);
});

it('refuse une période dont la fin précède le début', function () {
    expect(fn () => new StatisticsFilter(CarbonImmutable::parse('2027-03-01'), CarbonImmutable::parse('2027-02-01')))
        ->toThrow(InvalidArgumentException::class);
});

/*
 * Scénario 16 : rentabilité d'un véhicule sur un mois, recalculée à la main depuis les
 * factures, l'avoir, les dépenses et le loyer de leasing : résultat identique.
 */
it('retrouve à la main, depuis les documents, la marge d\'un véhicule sur un mois (scénario 16)', function () {
    CarbonImmutable::setTestNow('2027-03-01 08:00');
    $this->seed(FiscalReferenceSeeder::class);
    Company::query()->forceCreate(['id' => Company::SINGLETON_ID, 'legal_name' => 'Aviator SARL', 'invoice_legal_mentions' => 'Mentions de test']);
    $customer = Customer::factory()->create(['origin_agency_id' => $this->sfax->id]);
    $vehicle = rentaVehicle($this->sfax, $this->city, '160 TU 16');
    $other = rentaVehicle($this->sfax, $this->city, '160 TU 17');

    $lessor = Supplier::query()->create(['type' => 'leasing_company', 'name' => 'Leasing fictif', 'is_active' => true]);
    $garage = Supplier::query()->create(['type' => 'garage', 'name' => 'Garage Ennour', 'is_active' => true]);
    app(SaveFinancing::class)->handle($vehicle, null, [
        'type' => 'leasing', 'supplier_id' => $lessor->id, 'reference' => 'LS-16', 'starts_on' => '2027-02-10', 'first_due_on' => '2027-03-10',
        'ends_on' => '2030-02-10', 'monthly_amount_excl_tax' => '1 150,250', 'monthly_amount_incl_tax' => '1 368,798',
    ], $this->admin);

    $contract = fn (Vehicle $target, string $number) => Contract::query()->create([
        'number' => $number, 'agency_id' => $this->sfax->id, 'return_agency_id' => $this->sfax->id, 'vehicle_id' => $target->id,
        'vehicle_category_id' => $target->vehicle_category_id, 'customer_id' => $customer->id, 'starts_at' => '2027-03-02 09:00',
        'ends_at' => '2027-03-09 09:00', 'departed_at' => '2027-03-02 09:00', 'returned_at' => '2027-03-09 09:00', 'status' => ContractStatus::Returned,
        'mileage_policy' => Contract::MILEAGE_UNLIMITED, 'fuel_policy' => Contract::FUEL_SAME_LEVEL, 'daily_rate_amount' => '100.000',
        'rental_amount' => '700.000', 'options_amount' => '0.000', 'total_amount' => '700.000', 'quote' => [], 'deposit_expected_amount' => '500.000',
    ]);
    $invoice = function (int $contractId, InvoiceType $type, array $lines) use ($customer) {
        $invoice = Invoice::query()->create(['agency_id' => $this->sfax->id, 'type' => $type, 'customer_id' => $customer->id, 'contract_id' => $contractId]);
        foreach ($lines as $index => [$code, $amount, $label, $nature]) {
            InvoiceLine::query()->create([
                'invoice_id' => $invoice->id, 'position' => $index + 1, 'nature' => $nature, 'tax_code_id' => TaxCode::query()->where('code', $code)->value('id'),
                'label' => $label, 'quantity' => '1.000', 'unit_amount_excl_tax' => $amount, 'total_excl_tax_amount' => $amount,
            ]);
        }

        return app(IssueInvoice::class)->handle(app(ValidateInvoice::class)->handle($invoice, $this->admin), $this->admin);
    };

    $first = $contract($vehicle, 'CTR-2027-00160');
    CarbonImmutable::setTestNow('2027-03-09 10:00');
    $main = $invoice($first->id, InvoiceType::Invoice, [['RENTAL', '588.235', 'Location', InvoiceLineNature::Rental], ['GPS', '35.294', 'GPS', InvoiceLineNature::Option]]);
    CarbonImmutable::setTestNow('2027-03-15 10:00');
    $invoice($first->id, InvoiceType::Supplementary, [['RENTAL', '84.034', 'Jour supplémentaire', InvoiceLineNature::Rental]]);
    CarbonImmutable::setTestNow('2027-03-20 10:00');
    app(CreateCreditNote::class)->handle($main, [(int) $main->lines()->where('label', 'GPS')->value('id') => '35,294'], 'GPS en panne pendant la location', $this->admin);
    // Bruit : un autre véhicule facturé le même mois.
    $invoice($contract($other, 'CTR-2027-00161')->id, InvoiceType::Invoice, [['RENTAL', '999.000', 'Location', InvoiceLineNature::Rental]]);

    $record = app(RecordExpense::class);
    foreach ([['repair', '245.380', 'R1'], ['maintenance', '118.007', 'M1'], ['technical_inspection', '25.000', 'V1']] as [$nature, $amount, $number]) {
        $record->handle([
            'vehicle_id' => $vehicle->id, 'nature' => $nature, 'supplier_id' => $garage->id, 'document_number' => $number,
            'spent_on' => '2027-03-12', 'amount_excl_tax' => $amount, 'tax_rate' => '19', 'charge_month' => '2027-03-01',
        ], $this->admin);
    }

    CarbonImmutable::setTestNow('2027-04-02 10:00');
    app(MonthlyVehicleKpis::class)->compute(CarbonImmutable::parse('2027-03-01'));

    // À la main, ligne à ligne, depuis les documents du mois.
    $from = CarbonImmutable::parse('2027-03-01');
    $to = CarbonImmutable::parse('2027-04-01');
    $contractIds = Contract::query()->where('vehicle_id', $vehicle->id)->pluck('id');
    $byHand = Money::zero();
    foreach (Invoice::query()->whereIn('contract_id', $contractIds)->whereIn('type', ['invoice', 'supplementary'])->whereNotNull('number')->whereBetween('validated_at', [$from, $to])->get() as $document) {
        foreach ($document->lines as $line) {
            $byHand = $byHand->plus($line->total_excl_tax_amount);
        }
    }
    foreach (Invoice::query()->where('type', 'credit_note')->whereIn('credited_invoice_id', Invoice::query()->whereIn('contract_id', $contractIds)->pluck('id'))->whereBetween('validated_at', [$from, $to])->get() as $creditNote) {
        foreach ($creditNote->lines as $line) {
            $byHand = $byHand->minus($line->total_excl_tax_amount);
        }
    }
    foreach (Expense::query()->where('vehicle_id', $vehicle->id)->where('status', ExpenseStatus::Recorded)->where('charge_month', '2027-03-01')->get() as $expense) {
        $byHand = $byHand->minus($expense->amount_excl_tax);
    }
    foreach (FinancingInstallment::query()->whereHas('financing', fn ($query) => $query->where('vehicle_id', $vehicle->id))->where('charge_month', '2027-03-01')->get() as $installment) {
        $byHand = $byHand->minus($installment->amount_excl_tax);
    }

    // 588,235 + 35,294 + 84,034 − 35,294 − 245,380 − 118,007 − 25,000 − 1 150,250 = −866,368
    expect($byHand->toDecimalString())->toBe('-866.368');

    $this->actingAs($this->admin);
    $row = app(Profitability::class)->ranking(new StatisticsFilter($from, $from, vehicleId: $vehicle->id))[0];
    expect($row->margin->toDecimalString())->toBe($byHand->toDecimalString())
        ->and($row->revenue->toDecimalString())->toBe('672.269')
        ->and($row->estimatedCharges->toDecimalString())->toBe('0.000');
});
