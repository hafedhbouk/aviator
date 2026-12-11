<?php

use App\Domain\Billing\Actions\CreateCreditNote;
use App\Domain\Billing\Actions\IssueInvoice;
use App\Domain\Billing\Actions\ValidateInvoice;
use App\Domain\Expenses\Actions\CancelExpense;
use App\Domain\Expenses\Actions\RecordExpense;
use App\Domain\Fleet\Financing\Actions\SaveFinancing;
use App\Domain\Fleet\MileageLedger;
use App\Domain\Fleet\VehicleStatusService;
use App\Domain\Statistics\Jobs\RecomputeKpiMonth;
use App\Domain\Statistics\MonthlyVehicleKpis;
use App\Enums\ContractStatus;
use App\Enums\FinancingMode;
use App\Enums\InvoiceLineNature;
use App\Enums\InvoiceType;
use App\Enums\VehicleStatus;
use App\Models\Agency;
use App\Models\Company;
use App\Models\Contract;
use App\Models\Customer;
use App\Models\Expense;
use App\Models\FinancingInstallment;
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
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;

uses(RefreshDatabase::class);

/*
 * Phase 9, lot L2 : agrégat mensuel des indicateurs (D79 à D82). Jeu connu de mars 2027 :
 * - « leasing » (Sfax) : leasing 1 000 HT par mois et apport 3 600 sur 36 mensualités,
 *   assurance annuelle 1 200 (document du 01/01 au 31/12), réparation 300 + pièces 50 +
 *   carburant 20 (et une réparation annulée), deux contrats (22 jours entamés), une facture
 *   de 115 HT et un avoir de 42,017, 400 km (correction comprise) ;
 * - « achat » (Sousse) : acheté comptant 48 000 le 15/03, vignette 150 sans document,
 *   trois jours entamés en maintenance ;
 * - « sorti » (Sfax) : sorti du parc le 05/03 ;
 * - une facture de Sousse sans contrat (hors véhicule).
 */

beforeEach(function () {
    CarbonImmutable::setTestNow('2027-01-05 09:00');
    $this->seed(FiscalReferenceSeeder::class);
    Company::query()->forceCreate(['id' => Company::SINGLETON_ID, 'legal_name' => 'Aviator SARL', 'invoice_legal_mentions' => 'Mentions de test']);

    $this->admin = withTwoFactor(userWithProfile(Role::Admin));
    $this->sfax = Agency::factory()->create(['code' => 'SFX', 'name' => 'Sfax']);
    $this->sousse = Agency::factory()->create(['code' => 'SOU', 'name' => 'Sousse']);
    $this->category = VehicleCategory::factory()->create();
    $this->customer = Customer::factory()->create(['origin_agency_id' => $this->sfax->id]);

    $vehicle = fn (Agency $agency, array $attributes): Vehicle => Vehicle::factory()->create([
        'agency_id' => $agency->id, 'vehicle_category_id' => $this->category->id, 'mileage' => 10000, ...$attributes,
    ])->refresh();
    $this->leased = $vehicle($this->sfax, ['financing_mode' => FinancingMode::Leasing, 'acquired_on' => '2027-01-10']);
    $this->bought = $vehicle($this->sousse, ['financing_mode' => FinancingMode::Cash, 'acquired_on' => '2027-03-15', 'purchase_amount' => '48000.000']);
    $this->retired = $vehicle($this->sfax, ['financing_mode' => FinancingMode::Cash, 'acquired_on' => '2026-01-01', 'retired_on' => '2027-03-05']);

    $lessor = Supplier::query()->create(['type' => 'leasing_company', 'name' => 'Leasing fictif', 'is_active' => true]);
    $insurer = Supplier::query()->create(['type' => 'insurer', 'name' => 'Assurance fictive', 'is_active' => true]);
    $this->garage = Supplier::query()->create(['type' => 'garage', 'name' => 'Garage Ennour', 'is_active' => true]);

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
    $this->expense = fn (Vehicle $target, string $nature, string $amount, string $number) => $record->handle([
        'vehicle_id' => $target->id, 'nature' => $nature, 'supplier_id' => $this->garage->id, 'document_number' => $number,
        'spent_on' => '2027-03-05', 'amount_excl_tax' => $amount, 'tax_rate' => '19', 'charge_month' => '2027-03-01',
    ], $this->admin);
    ($this->expense)($this->leased, 'repair', '300.000', 'F1');
    ($this->expense)($this->leased, 'parts', '50.000', 'F2');
    ($this->expense)($this->leased, 'fuel', '20.000', 'F3');
    ($this->expense)($this->bought, 'road_tax', '150.000', 'F4');
    app(CancelExpense::class)->handle(($this->expense)($this->leased, 'repair', '999.000', 'F5'), 'Doublon de saisie', $this->admin);

    $first = kpiContract($this, $this->leased, 'CTR-2027-00001', '2027-03-10 09:00', '2027-03-13 10:00');
    kpiContract($this, $this->leased, 'CTR-2027-00002', '2027-03-13 15:00', '2027-04-02 08:00');

    CarbonImmutable::setTestNow('2027-03-12 10:00');
    $invoice = kpiInvoice($this, $this->sfax->id, [['RENTAL', '100.000', 'Location', InvoiceLineNature::Rental], ['GPS', '10.000', 'GPS', InvoiceLineNature::Option], ['CHILD_SEAT', '5.000', 'Siège enfant', InvoiceLineNature::Option]], $first->id);
    kpiInvoice($this, $this->sousse->id, [['RENTAL', '200.000', 'Frais divers', InvoiceLineNature::Rental]]);

    CarbonImmutable::setTestNow('2027-03-14 10:00');
    $rental = (int) $invoice->lines()->where('label', 'Location')->value('id');
    app(CreateCreditNote::class)->handle($invoice, [$rental => '42,017'], 'Geste commercial accordé au client', $this->admin);

    $ledger = app(MileageLedger::class);
    $ledger->write(Vehicle::query()->find($this->leased->id), 10450, $this->admin, CarbonImmutable::parse('2027-03-13 10:00'));
    $ledger->write(Vehicle::query()->find($this->leased->id), 10400, $this->admin, CarbonImmutable::parse('2027-03-14 10:00'), isCorrection: true, reason: 'Erreur de saisie');

    $status = app(VehicleStatusService::class);
    CarbonImmutable::setTestNow('2027-03-20 10:00');
    $status->transition($this->bought, VehicleStatus::Maintenance, actor: $this->admin, reason: 'Vidange');
    CarbonImmutable::setTestNow('2027-03-22 08:00');
    $status->transition($this->bought, VehicleStatus::Available, actor: $this->admin);

    CarbonImmutable::setTestNow('2027-04-02 10:00');
    $this->march = CarbonImmutable::parse('2027-03-01');
});

afterEach(fn () => CarbonImmutable::setTestNow());

function kpiContract(object $test, Vehicle $vehicle, string $number, string $departed, ?string $returned): Contract
{
    return Contract::query()->create([
        'number' => $number, 'agency_id' => $vehicle->agency_id, 'return_agency_id' => $vehicle->agency_id, 'vehicle_id' => $vehicle->id,
        'vehicle_category_id' => $vehicle->vehicle_category_id, 'customer_id' => $test->customer->id, 'starts_at' => $departed,
        'ends_at' => $returned ?? $departed, 'departed_at' => $departed, 'returned_at' => $returned,
        'status' => $returned !== null ? ContractStatus::Returned : ContractStatus::Active,
        'mileage_policy' => Contract::MILEAGE_UNLIMITED, 'fuel_policy' => Contract::FUEL_SAME_LEVEL, 'daily_rate_amount' => '100.000',
        'rental_amount' => '300.000', 'options_amount' => '0.000', 'total_amount' => '300.000', 'quote' => [], 'deposit_expected_amount' => '500.000',
    ]);
}

/**
 * @param  list<array{0: string, 1: string, 2: string, 3: InvoiceLineNature}>  $lines
 */
function kpiInvoice(object $test, int $agencyId, array $lines, ?int $contractId = null): Invoice
{
    $invoice = Invoice::query()->create(['agency_id' => $agencyId, 'type' => InvoiceType::Invoice, 'customer_id' => $test->customer->id, 'contract_id' => $contractId]);

    foreach ($lines as $index => [$code, $amount, $label, $nature]) {
        InvoiceLine::query()->create([
            'invoice_id' => $invoice->id, 'position' => $index + 1, 'nature' => $nature, 'tax_code_id' => TaxCode::query()->where('code', $code)->value('id'),
            'label' => $label, 'quantity' => '1.000', 'unit_amount_excl_tax' => $amount, 'total_excl_tax_amount' => $amount,
        ]);
    }

    return app(IssueInvoice::class)->handle(app(ValidateInvoice::class)->handle($invoice, $test->admin), $test->admin);
}

function kpiRow(Vehicle $vehicle, string $month = '2027-03-01'): ?KpiMonthlyVehicle
{
    return KpiMonthlyVehicle::query()->withoutGlobalScopes()->where('vehicle_id', $vehicle->id)->where('month', $month)->first();
}

/**
 * Valeurs calculées d'un mois, sans les horodatages, pour comparer deux calculs.
 *
 * @return array<int, array<string, mixed>>
 */
function kpiSnapshot(string $month = '2027-03-01'): array
{
    return DB::table(MonthlyVehicleKpis::TABLE)->where('month', $month)->orderBy('vehicle_id')->get()
        ->map(fn ($row) => collect((array) $row)->except(['id', 'computed_at', 'created_at', 'updated_at'])->all())
        ->keyBy('vehicle_id')->all();
}

it('calcule chaque colonne du mois sur le jeu connu', function () {
    expect(app(MonthlyVehicleKpis::class)->compute($this->march))->toBe(3);

    $leased = kpiRow($this->leased);
    expect($leased->revenue_excl_tax->toDecimalString())->toBe('72.983')          // 115,000 − avoir 42,017 (D80)
        ->and($leased->charge_leasing->toDecimalString())->toBe('1000.000')        // échéance du 15/03, HT
        ->and($leased->charge_initial_payment->toDecimalString())->toBe('100.000') // 3 600 ÷ 36
        ->and($leased->charge_insurance->toDecimalString())->toBe('101.917')       // 1 200 × 31 j ÷ 365 j, arrondi par cumul
        ->and($leased->charge_repair->toDecimalString())->toBe('350.000')          // réparation + pièces, l'annulée exclue
        ->and($leased->charge_fuel->toDecimalString())->toBe('20.000')
        ->and($leased->charge_purchase->toDecimalString())->toBe('0.000')          // leasing : pas de prix d'achat
        ->and($leased->rented_days)->toBe(22)                                      // 10 au 31, le 13 compté une fois
        ->and($leased->contracts_count)->toBe(2)
        ->and($leased->available_days)->toBe(31)
        ->and($leased->immobilised_days)->toBe(0)
        ->and($leased->km_driven)->toBe(400)
        ->and($leased->agency_id)->toBe($this->sfax->id)
        ->and($leased->is_dirty)->toBeFalse()
        ->and($leased->computed_at?->toDateTimeString())->toBe('2027-04-02 10:00:00');

    $bought = kpiRow($this->bought);
    expect($bought->charge_purchase->toDecimalString())->toBe('1000.000')          // 48 000 ÷ 48 mois (Q19)
        ->and($bought->charge_road_tax->toDecimalString())->toBe('150.000')        // sans document daté : au mois d'imputation
        ->and($bought->revenue_excl_tax->toDecimalString())->toBe('0.000')         // facture sans contrat : hors véhicule
        ->and($bought->available_days)->toBe(14)                                   // 15 au 31, moins 20, 21 et 22
        ->and($bought->immobilised_days)->toBe(3)
        ->and($bought->totalCharges()->toDecimalString())->toBe('1150.000');

    expect(kpiRow($this->retired)->available_days)->toBe(4); // 1er au 4, sorti le 5
});

it('compte le leasing une seule fois, comme les rapports de coûts (scénario 15)', function () {
    app(MonthlyVehicleKpis::class)->compute($this->march);

    $total = KpiMonthlyVehicle::query()->withoutGlobalScopes()->where('month', '2027-03-01')->get()
        ->reduce(fn (Money $sum, KpiMonthlyVehicle $row) => $sum->plus($row->charge_leasing), Money::zero());

    expect($total->toDecimalString())->toBe('1000.000')
        ->and(FinancingInstallment::query()->where('charge_month', '2027-03-01')->count())->toBe(1);
});

it('répartit sans perte l\'assurance, l\'apport et le prix d\'achat', function () {
    $months = collect(range(0, 11))->map(fn (int $i) => CarbonImmutable::parse('2027-01-01')->addMonthsNoOverflow($i));
    $insurance = $months->reduce(fn (Money $sum, CarbonImmutable $month) => $sum->plus(
        MonthlyVehicleKpis::coverageShare(Money::of('1200.000'), CarbonImmutable::parse('2027-01-01'), CarbonImmutable::parse('2027-12-31'), $month)
    ), Money::zero());
    expect($insurance->toDecimalString())->toBe('1200.000');

    $purchase = collect(range(0, 49))->reduce(fn (Money $sum, int $i) => $sum->plus(
        MonthlyVehicleKpis::linearShare(Money::of('1000.000'), CarbonImmutable::parse('2027-03-15'), 48, CarbonImmutable::parse('2027-03-01')->addMonthsNoOverflow($i)) ?? Money::zero()
    ), Money::zero());
    expect($purchase->toDecimalString())->toBe('1000.000')
        ->and(MonthlyVehicleKpis::linearShare(Money::of('1000.000'), CarbonImmutable::parse('2027-03-15'), 48, CarbonImmutable::parse('2027-02-01')))->toBeNull()
        ->and(MonthlyVehicleKpis::linearShare(Money::of('1000.000'), CarbonImmutable::parse('2027-03-15'), 48, CarbonImmutable::parse('2031-03-01')))->toBeNull();
});

it('compte l\'assurance au mois d\'imputation quand la répartition est désactivée (Q58)', function () {
    $settings = app(StatisticsSettings::class);
    $settings->spread_annual_costs = false;
    $settings->save();

    app(MonthlyVehicleKpis::class)->compute($this->march);
    app(MonthlyVehicleKpis::class)->compute(CarbonImmutable::parse('2027-01-01'));

    expect(kpiRow($this->leased)->charge_insurance->toDecimalString())->toBe('0.000')
        ->and(kpiRow($this->leased, '2027-01-01')->charge_insurance->toDecimalString())->toBe('1200.000');
});

it('utilise la durée de détention prévue du véhicule avant la valeur par défaut', function () {
    $this->bought->forceFill(['planned_holding_months' => 24])->save();

    app(MonthlyVehicleKpis::class)->compute($this->march);

    expect(kpiRow($this->bought)->charge_purchase->toDecimalString())->toBe('2000.000');
});

it('marque à recalculer les mois touchés par chaque événement', function (Closure $event, string $vehicle, string $month) {
    $kpis = app(MonthlyVehicleKpis::class);
    foreach (['2027-01-01', '2027-02-01', '2027-03-01', '2027-04-01'] as $computed) {
        $kpis->compute(CarbonImmutable::parse($computed));
    }
    expect(DB::table(MonthlyVehicleKpis::TABLE)->where('is_dirty', true)->count())->toBe(0);

    $event->call($this);

    expect(kpiRow($this->{$vehicle}, $month)?->is_dirty)->toBeTrue();
})->with([
    'dépense saisie' => [function () {
        ($this->expense)($this->leased, 'maintenance', '80.000', 'F9');
    }, 'leased', '2027-03-01'],
    'dépense annulée' => [function () {
        app(CancelExpense::class)->handle(Expense::query()->where('document_number', 'F1')->first(), 'Erreur', $this->admin);
    }, 'leased', '2027-03-01'],
    'facture validée' => [function () {
        CarbonImmutable::setTestNow('2027-04-02 11:00');
        kpiInvoice($this, $this->sfax->id, [['RENTAL', '50.000', 'Location', InvoiceLineNature::Rental]], Contract::query()->where('number', 'CTR-2027-00002')->value('id'));
    }, 'leased', '2027-04-01'],
    'avoir' => [function () {
        $invoice = Invoice::query()->where('contract_id', Contract::query()->where('number', 'CTR-2027-00001')->value('id'))->where('type', 'invoice')->first();
        $line = (int) $invoice->lines()->where('label', 'GPS')->value('id');
        app(CreateCreditNote::class)->handle($invoice, [$line => '5,000'], 'Option non fournie au client', $this->admin);
    }, 'leased', '2027-04-01'],
    'échéance de financement' => [function () {
        FinancingInstallment::query()->where('charge_month', '2027-03-01')->first()->forceFill(['interest_amount' => '0.000'])->save();
    }, 'leased', '2027-03-01'],
    'contrat restitué' => [function () {
        Contract::query()->where('number', 'CTR-2027-00002')->first()->forceFill(['returned_at' => '2027-03-30 18:00'])->save();
    }, 'leased', '2027-03-01'],
    'changement de statut' => [function () {
        app(VehicleStatusService::class)->transition($this->leased, VehicleStatus::Unavailable, actor: $this->admin, reason: 'Sinistre');
    }, 'leased', '2027-04-01'],
    'relevé de kilométrage' => [function () {
        app(MileageLedger::class)->write(Vehicle::query()->find($this->leased->id), 10900, $this->admin, CarbonImmutable::parse('2027-04-01 10:00'));
    }, 'leased', '2027-04-01'],
    'date d\'acquisition corrigée' => [function () {
        $this->bought->forceFill(['acquired_on' => '2027-01-20'])->save();
    }, 'bought', '2027-02-01'],
]);

it('recalcule à 02:30 les mois marqués, le mois en cours et le précédent', function () {
    $kpis = app(MonthlyVehicleKpis::class);
    $kpis->compute(CarbonImmutable::parse('2027-01-01'));
    DB::table(MonthlyVehicleKpis::TABLE)->where('month', '2027-01-01')->update(['is_dirty' => true]);

    expect($kpis->recomputeDirty())->toBe(['2027-01-01', '2027-03-01', '2027-04-01'])
        ->and(DB::table(MonthlyVehicleKpis::TABLE)->where('is_dirty', true)->count())->toBe(0)
        ->and(kpiRow($this->leased)->rented_days)->toBe(22);

    $event = collect(app(Schedule::class)->events())->firstWhere('description', 'stats-kpis');
    expect($event)->not->toBeNull()
        ->and($event->expression)->toBe('30 2 * * *');
});

it('reconstruit à l\'identique, et efface la ligne d\'un véhicule qui n\'a plus rien', function () {
    $kpis = app(MonthlyVehicleKpis::class);
    $kpis->compute($this->march);
    $first = kpiSnapshot();

    DB::table(MonthlyVehicleKpis::TABLE)->delete();
    expect($kpis->rebuild())->toBe(16); // janvier 2026 (plus ancienne acquisition) à avril 2027
    expect(kpiSnapshot())->toBe($first);

    // Une ligne sans objet (véhicule hors du parc, sans document) disparaît au recalcul.
    DB::table(MonthlyVehicleKpis::TABLE)->insert(['vehicle_id' => $this->bought->id, 'agency_id' => $this->sousse->id, 'month' => '2027-02-01', 'is_dirty' => true]);
    $kpis->compute(CarbonImmutable::parse('2027-02-01'));
    expect(kpiRow($this->bought, '2027-02-01'))->toBeNull();
});

it('recalcule un mois par la file et par la commande', function () {
    dispatch_sync(new RecomputeKpiMonth('2027-03-01'));
    expect(kpiRow($this->leased)->charge_leasing->toDecimalString())->toBe('1000.000');

    DB::table(MonthlyVehicleKpis::TABLE)->delete();
    $this->artisan('aviator:stats:rebuild', ['--month' => '2027-03'])
        ->expectsOutputToContain('Mois 2027-03 recalculé : 3 véhicule(s).')
        ->assertSuccessful();
    $this->artisan('aviator:stats:rebuild', ['--month' => '03/2027'])->assertExitCode(2);
});

it('lit 50 véhicules sur 36 mois en moins de 3 secondes', function () {
    $vehicles = Vehicle::factory()->count(47)->create(['agency_id' => $this->sfax->id, 'vehicle_category_id' => $this->category->id]);
    DB::table(MonthlyVehicleKpis::TABLE)->delete();

    $rows = [];
    foreach ([...$vehicles->all(), $this->leased, $this->bought, $this->retired] as $vehicle) {
        for ($i = 0; $i < 36; $i++) {
            $rows[] = [
                'vehicle_id' => $vehicle->id, 'agency_id' => $vehicle->agency_id, 'vehicle_category_id' => $vehicle->vehicle_category_id,
                'month' => CarbonImmutable::parse('2024-04-01')->addMonthsNoOverflow($i)->toDateString(), 'revenue_excl_tax' => '2500.125',
                'charge_leasing' => '900.000', 'charge_repair' => '75.500', 'rented_days' => 20, 'available_days' => 30, 'km_driven' => 2500, 'is_dirty' => false,
            ];
        }
    }
    foreach (array_chunk($rows, 500) as $chunk) {
        DB::table(MonthlyVehicleKpis::TABLE)->insert($chunk);
    }

    $this->actingAs($this->admin);
    $started = hrtime(true);
    $lines = KpiMonthlyVehicle::query()->whereBetween('month', ['2024-04-01', '2027-03-01'])->get();
    $margin = $lines->reduce(fn (Money $sum, KpiMonthlyVehicle $row) => $sum->plus($row->revenue_excl_tax)->minus($row->totalCharges()), Money::zero());
    $seconds = (hrtime(true) - $started) / 1e9;

    expect($lines)->toHaveCount(1800)
        ->and($margin->toDecimalString())->toBe('2744325.000') // 1 800 × (2 500,125 − 975,500)
        ->and($seconds)->toBeLessThan(3.0);
});
