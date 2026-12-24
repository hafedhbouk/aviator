<?php

use App\Domain\Billing\Actions\CreateCreditNote;
use App\Domain\Billing\Actions\IssueInvoice;
use App\Domain\Billing\Actions\ValidateInvoice;
use App\Domain\Expenses\Actions\CancelExpense;
use App\Domain\Expenses\Actions\RecordExpense;
use App\Domain\Fleet\Financing\Actions\SaveFinancing;
use App\Domain\Statistics\MonthlyVehicleKpis;
use App\Domain\Statistics\Profitability;
use App\Domain\Statistics\StatisticsFilter;
use App\Domain\Statistics\VehicleBookValue;
use App\Domain\Statistics\VehicleProfitabilitySheet;
use App\Enums\ContractStatus;
use App\Enums\FinancingMode;
use App\Enums\InvoiceLineNature;
use App\Enums\InvoiceType;
use App\Filament\Resources\Expenses\Pages\ListExpenses;
use App\Filament\Resources\Vehicles\Pages\ViewVehicle;
use App\Filament\Resources\Vehicles\RelationManagers\ProfitabilityRelationManager;
use App\Models\Agency;
use App\Models\Company;
use App\Models\Contract;
use App\Models\Customer;
use App\Models\Invoice;
use App\Models\InvoiceLine;
use App\Models\KpiMonthlyVehicle;
use App\Models\Supplier;
use App\Models\TaxCode;
use App\Models\Vehicle;
use App\Models\VehicleCategory;
use App\Models\VehicleDocument;
use App\Settings\StatisticsSettings;
use App\Support\Authorization\Role;
use App\Support\Money\Money;
use Carbon\CarbonImmutable;
use Database\Seeders\FiscalReferenceSeeder;
use Filament\Actions\Testing\TestAction;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;

uses(RefreshDatabase::class);

/*
 * Avenant « Évolutions du parc », lots E1 et E2 : rentabilité sur la fiche du véhicule,
 * mois par mois et détail ligne par ligne, valeur nette de gestion, filtre « Véhicule » des
 * dépenses. Jeu de mars 2027 posé par les vraies actions (factures, avoir, dépenses,
 * leasing, assurance répartie), puis agrégat calculé par MonthlyVehicleKpis : le détail
 * doit redonner exactement ses chiffres.
 */

beforeEach(function () {
    CarbonImmutable::setTestNow('2027-01-05 09:00');
    $this->seed(FiscalReferenceSeeder::class);
    Company::query()->forceCreate(['id' => Company::SINGLETON_ID, 'legal_name' => 'Aviator SARL', 'invoice_legal_mentions' => 'Mentions de test']);

    $this->admin = withTwoFactor(userWithProfile(Role::Admin));
    $this->sfax = Agency::factory()->create(['code' => 'SFX', 'name' => 'Sfax']);
    $this->agentSfax = withTwoFactor(userWithProfile(Role::AgencyUser, ['agency_id' => $this->sfax->id]));
    $category = VehicleCategory::factory()->create();
    $this->customer = Customer::factory()->create(['origin_agency_id' => $this->sfax->id]);

    $vehicle = fn (array $attributes): Vehicle => Vehicle::factory()->create([
        'agency_id' => $this->sfax->id, 'vehicle_category_id' => $category->id, 'mileage' => 10000, ...$attributes,
    ])->refresh();
    $this->leased = $vehicle(['financing_mode' => FinancingMode::Leasing, 'acquired_on' => '2027-01-10', 'plate_number' => '210 TU 1001']);
    $this->bought = $vehicle(['financing_mode' => FinancingMode::Cash, 'acquired_on' => '2027-03-15', 'purchase_amount' => '48000.000', 'plate_number' => '210 TU 1002']);

    $lessor = Supplier::query()->create(['type' => 'leasing_company', 'name' => 'Leasing fictif', 'is_active' => true]);
    $insurer = Supplier::query()->create(['type' => 'insurer', 'name' => 'Assurance fictive', 'is_active' => true]);
    $garage = Supplier::query()->create(['type' => 'garage', 'name' => 'Garage Ennour', 'is_active' => true]);

    app(SaveFinancing::class)->handle($this->leased, null, [
        'type' => 'leasing', 'supplier_id' => $lessor->id, 'reference' => 'LS-1', 'starts_on' => '2027-02-15', 'first_due_on' => '2027-03-15',
        'ends_on' => '2030-02-15', 'monthly_amount_excl_tax' => '1 000,000', 'monthly_amount_incl_tax' => '1 190,000', 'initial_payment_amount' => '3 600,000',
    ], $this->admin);

    $policy = VehicleDocument::query()->create([
        'vehicle_id' => $this->leased->id, 'type' => 'insurance', 'supplier_id' => $insurer->id, 'reference' => 'POL-1',
        'valid_from' => '2027-01-01', 'valid_until' => '2027-12-31', 'amount' => '1200.000',
    ]);
    $record = app(RecordExpense::class);
    $record->handle([
        'vehicle_id' => $this->leased->id, 'nature' => 'insurance', 'supplier_id' => $insurer->id, 'document_number' => 'POL-1',
        'spent_on' => '2027-01-05', 'amount_excl_tax' => '1200.000', 'tax_rate' => '0', 'charge_month' => '2027-01-01',
    ], $this->admin, document: $policy);

    CarbonImmutable::setTestNow('2027-03-10 08:00');
    $expense = fn (Vehicle $target, string $nature, string $amount, string $number) => $record->handle([
        'vehicle_id' => $target->id, 'nature' => $nature, 'supplier_id' => $garage->id, 'document_number' => $number,
        'spent_on' => '2027-03-05', 'amount_excl_tax' => $amount, 'tax_rate' => '19', 'charge_month' => '2027-03-01',
    ], $this->admin);
    $this->repair = $expense($this->leased, 'repair', '300.000', 'F1');
    $expense($this->leased, 'parts', '50.000', 'F2');
    $this->roadTax = $expense($this->bought, 'road_tax', '150.000', 'F4');
    app(CancelExpense::class)->handle($expense($this->leased, 'repair', '999.000', 'F5'), 'Doublon de saisie', $this->admin);

    $contract = Contract::query()->create([
        'number' => 'CTR-2027-00001', 'agency_id' => $this->sfax->id, 'return_agency_id' => $this->sfax->id, 'vehicle_id' => $this->leased->id,
        'vehicle_category_id' => $this->leased->vehicle_category_id, 'customer_id' => $this->customer->id, 'starts_at' => '2027-03-10 09:00',
        'ends_at' => '2027-03-13 10:00', 'departed_at' => '2027-03-10 09:00', 'returned_at' => '2027-03-13 10:00', 'status' => ContractStatus::Returned,
        'mileage_policy' => Contract::MILEAGE_UNLIMITED, 'fuel_policy' => Contract::FUEL_SAME_LEVEL, 'daily_rate_amount' => '100.000',
        'rental_amount' => '300.000', 'options_amount' => '0.000', 'total_amount' => '300.000', 'quote' => [], 'deposit_expected_amount' => '500.000',
    ]);

    CarbonImmutable::setTestNow('2027-03-12 10:00');
    $invoice = Invoice::query()->create(['agency_id' => $this->sfax->id, 'type' => InvoiceType::Invoice, 'customer_id' => $this->customer->id, 'contract_id' => $contract->id]);
    InvoiceLine::query()->create([
        'invoice_id' => $invoice->id, 'position' => 1, 'nature' => InvoiceLineNature::Rental, 'tax_code_id' => TaxCode::query()->where('code', 'RENTAL')->value('id'),
        'label' => 'Location', 'quantity' => '1.000', 'unit_amount_excl_tax' => '300.000', 'total_excl_tax_amount' => '300.000',
    ]);
    $this->invoice = app(IssueInvoice::class)->handle(app(ValidateInvoice::class)->handle($invoice, $this->admin), $this->admin);

    CarbonImmutable::setTestNow('2027-03-14 10:00');
    app(CreateCreditNote::class)->handle($this->invoice, [(int) $this->invoice->lines()->value('id') => '42,017'], 'Geste commercial accordé au client', $this->admin);

    CarbonImmutable::setTestNow('2027-04-02 10:00');
    $this->march = CarbonImmutable::parse('2027-03-01');
    app(MonthlyVehicleKpis::class)->compute($this->march);
    app(MonthlyVehicleKpis::class)->compute(CarbonImmutable::parse('2027-04-01'));
});

afterEach(fn () => CarbonImmutable::setTestNow());

function sheetKpi(Vehicle $vehicle, string $month = '2027-03-01'): KpiMonthlyVehicle
{
    return KpiMonthlyVehicle::query()->withoutGlobalScopes()->where('vehicle_id', $vehicle->id)->where('month', $month)->firstOrFail();
}

/**
 * @param  list<array{label: string, amount: Money}>  $lines
 * @return array<string, string>
 */
function sheetLines(array $lines): array
{
    return collect($lines)->mapWithKeys(fn (array $line): array => [$line['label'] => $line['amount']->toDecimalString()])->all();
}

it('détaille un mois ligne par ligne et retombe exactement sur l\'agrégat', function () {
    $this->actingAs($this->admin);
    $sheet = app(VehicleProfitabilitySheet::class);

    $detail = $sheet->monthDetail($this->leased, $this->march);
    $aggregate = VehicleProfitabilitySheet::monthRow(sheetKpi($this->leased));

    expect(sheetLines($detail['revenue']))->toBe([
        'Facture · contrat CTR-2027-00001' => '300.000',
        'Avoir sur la facture '.$this->invoice->number => '-42.017',
    ])
        ->and(sheetLines($detail['operating']))->toBe([
            'Assurance · Assurance fictive · part du mois (couverture du 01/01/2027 au 31/12/2027)' => '101.917',
            'Réparations · Garage Ennour' => '300.000',
            'Pièces · Garage Ennour' => '50.000',
            'Loyer de leasing HT · échéance n° 1' => '1000.000',
        ])
        ->and(sheetLines($detail['estimated']))->toBe(['Apport du leasing réparti (estimation)' => '100.000']);

    foreach (['revenue', 'operating', 'estimated', 'margin'] as $key) {
        expect($detail['totals'][$key]->toDecimalString())->toBe($aggregate[$key]->toDecimalString(), $key);
    }
    expect($aggregate['margin']->toDecimalString())->toBe('-1293.934');   // 257,983 − 1 451,917 − 100

    $bought = $sheet->monthDetail($this->bought, $this->march);
    expect(sheetLines($bought['operating']))->toBe(['Vignette · Garage Ennour' => '150.000'])
        ->and(sheetLines($bought['estimated']))->toBe(['Prix d\'achat réparti (estimation)' => '1000.000'])
        ->and($bought['totals']['margin']->toDecimalString())->toBe(VehicleProfitabilitySheet::monthRow(sheetKpi($this->bought))['margin']->toDecimalString());
});

it('suit le réglage de répartition de l\'assurance, comme l\'agrégat (Q58)', function () {
    $settings = app(StatisticsSettings::class);
    $settings->spread_annual_costs = false;
    $settings->save();
    app(MonthlyVehicleKpis::class)->compute($this->march);
    app(MonthlyVehicleKpis::class)->compute(CarbonImmutable::parse('2027-01-01'));
    $this->actingAs($this->admin);
    $sheet = app(VehicleProfitabilitySheet::class);

    $march = $sheet->monthDetail($this->leased, $this->march);
    $january = $sheet->monthDetail($this->leased, CarbonImmutable::parse('2027-01-01'));

    expect(collect($march['operating'])->pluck('label')->filter(fn (string $label) => str_starts_with($label, 'Assurance'))->all())->toBe([])
        ->and(sheetLines($january['operating']))->toBe(['Assurance · Assurance fictive' => '1200.000'])
        ->and($march['totals']['operating']->toDecimalString())->toBe(VehicleProfitabilitySheet::monthRow(sheetKpi($this->leased))['operating']->toDecimalString())
        ->and($january['totals']['operating']->toDecimalString())->toBe(VehicleProfitabilitySheet::monthRow(sheetKpi($this->leased, '2027-01-01'))['operating']->toDecimalString());
});

it('donne sur 12 mois les chiffres de l\'onglet « Rentabilité » des statistiques', function () {
    $this->actingAs($this->admin);
    $data = app(VehicleProfitabilitySheet::class)->twelveMonths($this->leased);
    $expected = app(Profitability::class)->ranking(StatisticsFilter::twelveMonths(vehicleId: $this->leased->id))[0];

    expect($data['row']?->vehicle->id)->toBe($this->leased->id)
        ->and($data['row']?->margin->toDecimalString())->toBe($expected->margin->toDecimalString())
        ->and($data['row']?->revenue->toDecimalString())->toBe('257.983')
        ->and($data['filter']->from->toDateString())->toBe('2026-05-01')
        ->and($data['filter']->to->toDateString())->toBe('2027-04-01')
        ->and($data['computed_at']?->toDateTimeString())->toBe('2027-04-02 10:00:00');

    $months = app(VehicleProfitabilitySheet::class)->months($this->leased);
    // Janvier existe aussi : l'assurance y est imputée et le mois a été marqué puis calculé.
    expect(array_slice(array_map(fn (array $row) => $row['month']->toDateString(), $months), 0, 2))->toBe(['2027-04-01', '2027-03-01'])
        ->and($months[1]['margin']->toDecimalString())->toBe('-1293.934');

    // Graphique : 24 emplacements, un par mois ; février n'a pas de ligne dans l'agrégat.
    $slots = VehicleProfitabilitySheet::monthSlots($months);
    expect($slots)->toHaveCount(24)
        ->and($slots[0]['month']->toDateString())->toBe('2025-05-01')
        ->and($slots[23]['margin']?->toDecimalString())->toBe($months[0]['margin']->toDecimalString())
        ->and($slots[21]['month']->toDateString())->toBe('2027-02-01')
        ->and($slots[21]['margin'])->toBeNull();
});

it('calcule la valeur nette de gestion comme la somme des charges estimées de l\'agrégat (D140)', function () {
    $this->actingAs($this->admin);
    $bookValue = app(VehicleBookValue::class);

    // Acheté 48 000 le 15/03/2027, 48 mois par défaut : mars et avril déjà comptés.
    $bought = $bookValue->for($this->bought);
    expect($bought['kind'])->toBe('purchase')
        ->and($bought['months'])->toBe(48)
        ->and($bought['default_months'])->toBeTrue()
        ->and($bought['elapsed_months'])->toBe(2)
        ->and($bought['spread']->toDecimalString())->toBe('2000.000')
        ->and($bought['remaining']->toDecimalString())->toBe('46000.000')
        ->and($bought['last_month']->toDateString())->toBe('2031-02-01');

    $aggregated = KpiMonthlyVehicle::query()->withoutGlobalScopes()->where('vehicle_id', $this->bought->id)->get()
        ->reduce(fn (Money $sum, KpiMonthlyVehicle $line) => $sum->plus($line->charge_purchase), Money::zero());
    expect($bought['spread']->toDecimalString())->toBe($aggregated->toDecimalString());

    // Leasing : apport de 3 600 sur 36 mensualités depuis mars 2027.
    $leased = $bookValue->for($this->leased);
    expect($leased['kind'])->toBe('initial_payment')
        ->and($leased['spread']->toDecimalString())->toBe('200.000')
        ->and($leased['remaining']->toDecimalString())->toBe('3400.000');

    // Durée de détention saisie : elle prime sur la valeur par défaut (Q19).
    $this->bought->forceFill(['planned_holding_months' => 24])->save();
    $short = $bookValue->for($this->bought->refresh());
    expect($short['default_months'])->toBeFalse()
        ->and($short['spread']->toDecimalString())->toBe('4000.000')
        ->and($bookValue->for($this->bought, CarbonImmutable::parse('2030-01-01'))['remaining']->toDecimalString())->toBe('0.000')
        ->and($bookValue->for($this->bought, CarbonImmutable::parse('2027-02-01'))['spread']->toDecimalString())->toBe('0.000');

    $nothing = Vehicle::factory()->create(['agency_id' => $this->sfax->id, 'financing_mode' => FinancingMode::Cash, 'purchase_amount' => null]);
    expect($bookValue->for($nothing))->toBeNull();
});

it('montre les cartes et l\'onglet au siège, jamais à l\'agence', function () {
    $this->actingAs($this->admin);
    Livewire::test(ViewVehicle::class, ['record' => $this->leased->getRouteKey()])
        ->assertSee('Rentabilité · 12 mois')
        ->assertSee('Valeur nette de gestion')
        ->assertSee('Apport restant à répartir')
        ->assertSee('Voir dans les statistiques');

    expect(ProfitabilityRelationManager::canViewForRecord($this->leased, ViewVehicle::class))->toBeTrue();

    $this->actingAs($this->agentSfax);
    Livewire::test(ViewVehicle::class, ['record' => $this->leased->getRouteKey()])
        ->assertOk()
        ->assertDontSee('Rentabilité · 12 mois')
        ->assertDontSee('Valeur nette de gestion');

    expect(ProfitabilityRelationManager::canViewForRecord($this->leased, ViewVehicle::class))->toBeFalse();
});

it('liste les mois du véhicule et ouvre le détail d\'un mois', function () {
    $this->actingAs($this->admin);
    $march = sheetKpi($this->leased);

    Livewire::test(ProfitabilityRelationManager::class, ['ownerRecord' => $this->leased, 'pageClass' => ViewVehicle::class])
        ->assertCanSeeTableRecords([$march, sheetKpi($this->leased, '2027-04-01')])
        ->assertCanNotSeeTableRecords([sheetKpi($this->bought)])
        ->assertSee('Marge estimée mois par mois')
        ->mountAction(TestAction::make('detail')->table($march))
        ->assertMountedActionModalSee('Loyer de leasing HT · échéance n° 1')
        ->assertMountedActionModalSee('Avoir sur la facture '.$this->invoice->number)
        ->assertMountedActionModalDontSee('ne sont pas à jour');
});

it('signale un mois dont les statistiques ne sont plus à jour', function () {
    $this->actingAs($this->admin);
    app(RecordExpense::class)->handle([
        'vehicle_id' => $this->leased->id, 'nature' => 'repair', 'document_number' => 'F9',
        'spent_on' => '2027-03-20', 'amount_excl_tax' => '80.000', 'tax_rate' => '19', 'charge_month' => '2027-03-01',
    ], $this->admin);

    Livewire::test(ProfitabilityRelationManager::class, ['ownerRecord' => $this->leased, 'pageClass' => ViewVehicle::class])
        ->mountAction(TestAction::make('detail')->table(sheetKpi($this->leased)))
        ->assertMountedActionModalSee('ne sont pas à jour');
});

it('filtre la liste des dépenses sur un véhicule', function () {
    $this->actingAs($this->admin);
    CarbonImmutable::setTestNow('2027-03-20 10:00');

    Livewire::test(ListExpenses::class)
        ->filterTable('vehicle_id', $this->bought->id)
        ->assertCanSeeTableRecords([$this->roadTax])
        ->assertCanNotSeeTableRecords([$this->repair]);
});
