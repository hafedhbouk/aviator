<?php

use App\Domain\Billing\Actions\CreateCreditNote;
use App\Domain\Billing\Actions\IssueInvoice;
use App\Domain\Billing\Actions\ValidateInvoice;
use App\Domain\Fleet\Financing\Actions\SaveFinancing;
use App\Domain\Statistics\CustomersReport;
use App\Domain\Statistics\StatisticsFilter;
use App\Enums\ContractStatus;
use App\Enums\CustomerType;
use App\Enums\FinancingMode;
use App\Enums\IncidentStatus;
use App\Enums\InvoiceLineNature;
use App\Enums\InvoiceType;
use App\Enums\VehicleDocumentType;
use App\Models\Agency;
use App\Models\Company;
use App\Models\Contract;
use App\Models\Customer;
use App\Models\Deposit;
use App\Models\DepositMovement;
use App\Models\Incident;
use App\Models\Invoice;
use App\Models\InvoiceLine;
use App\Models\MaintenancePlan;
use App\Models\PaymentMethod;
use App\Models\Supplier;
use App\Models\TaxCode;
use App\Models\Vehicle;
use App\Models\VehicleCategory;
use App\Models\VehicleDocument;
use App\Support\Authorization\Role;
use Carbon\CarbonImmutable;
use Database\Seeders\FiscalReferenceSeeder;
use Database\Seeders\PaymentMethodSeeder;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use OpenSpout\Reader\XLSX\Reader;
use Spatie\Activitylog\Models\Activity;

uses(RefreshDatabase::class);

/*
 * Phase 9, lot L6 : clients et risques (I-18 à I-22, D83). Mars 2027 : trois clients
 * actifs (dont un qui revient et une entreprise), un nouveau client sans location,
 * factures et avoir, une facture impayée ancienne, une retenue sur caution, deux
 * sinistres, un retard et des échéances.
 */

beforeEach(function () {
    CarbonImmutable::setTestNow('2027-01-10 09:00');
    $this->seed(FiscalReferenceSeeder::class);
    Company::query()->forceCreate(['id' => Company::SINGLETON_ID, 'legal_name' => 'Aviator SARL', 'invoice_legal_mentions' => 'Mentions de test']);
    $this->superAdmin = withTwoFactor(userWithProfile(Role::SuperAdmin));
    $this->admin = withTwoFactor(userWithProfile(Role::Admin));
    $this->sfax = Agency::factory()->create(['code' => 'SFX', 'name' => 'Sfax']);
    $this->sousse = Agency::factory()->create(['code' => 'SOU', 'name' => 'Sousse']);
    $category = VehicleCategory::factory()->create();
    $this->vehicle = Vehicle::factory()->create(['agency_id' => $this->sfax->id, 'vehicle_category_id' => $category->id, 'financing_mode' => FinancingMode::Leasing]);

    $this->loyal = Customer::factory()->create(['origin_agency_id' => $this->sfax->id, 'first_name' => 'Amel', 'last_name' => 'Fidèle', 'phone' => '+216 22 111 222', 'email' => 'amel@example.test']);
    $this->company = Customer::factory()->create(['origin_agency_id' => $this->sfax->id, 'type' => CustomerType::Company, 'company_name' => 'Société Alpha', 'phone' => '+216 71 000 000']);
    $this->other = Customer::factory()->create(['origin_agency_id' => $this->sousse->id, 'first_name' => 'Karim', 'last_name' => 'Nouveau']);

    $this->contract = function (Customer $customer, string $departed, ContractStatus $status = ContractStatus::Returned, ?string $endsAt = null) {
        static $n = 0;
        $n++;

        return Contract::query()->create([
            'number' => 'CTR-2027-'.str_pad((string) $n, 5, '0', STR_PAD_LEFT), 'agency_id' => $this->sfax->id, 'return_agency_id' => $this->sfax->id,
            'vehicle_id' => $this->vehicle->id, 'vehicle_category_id' => $this->vehicle->vehicle_category_id, 'customer_id' => $customer->id,
            'starts_at' => $departed, 'ends_at' => $endsAt ?? $departed, 'departed_at' => $departed,
            'returned_at' => $status === ContractStatus::Returned ? $departed : null, 'status' => $status,
            'mileage_policy' => Contract::MILEAGE_UNLIMITED, 'fuel_policy' => Contract::FUEL_SAME_LEVEL, 'daily_rate_amount' => '100.000',
            'rental_amount' => '100.000', 'options_amount' => '0.000', 'total_amount' => '100.000', 'quote' => [], 'deposit_expected_amount' => '500.000',
        ]);
    };
    $this->invoice = function (Customer $customer, string $amount, ?Contract $contract = null, ?Agency $agency = null) {
        $invoice = Invoice::query()->create(['agency_id' => ($agency ?? $this->sfax)->id, 'type' => InvoiceType::Invoice, 'customer_id' => $customer->id, 'contract_id' => $contract?->id]);
        InvoiceLine::query()->create([
            'invoice_id' => $invoice->id, 'position' => 1, 'nature' => InvoiceLineNature::Rental, 'tax_code_id' => TaxCode::query()->where('code', 'RENTAL')->value('id'),
            'label' => 'Location', 'quantity' => '1.000', 'unit_amount_excl_tax' => $amount, 'total_excl_tax_amount' => $amount,
        ]);

        return app(IssueInvoice::class)->handle(app(ValidateInvoice::class)->handle($invoice, $this->admin), $this->admin);
    };

    // Janvier : Amel loue déjà (elle « revient » en mars) ; une facture de Sousse reste impayée.
    ($this->contract)($this->loyal, '2027-01-12 09:00');
    $this->oldUnpaid = ($this->invoice)($this->other, '200.000', null, $this->sousse);

    CarbonImmutable::setTestNow('2027-03-05 09:00');
    $this->late = Customer::factory()->create(['origin_agency_id' => $this->sfax->id, 'first_name' => 'Nadia', 'last_name' => 'Récente']);
    ($this->contract)($this->loyal, '2027-03-02 09:00');
    ($this->contract)($this->loyal, '2027-03-15 09:00');
    ($this->contract)($this->company, '2027-03-08 09:00');
    ($this->contract)($this->other, '2027-03-20 09:00', ContractStatus::Active, '2027-03-30 09:00'); // en retard au 02/04

    CarbonImmutable::setTestNow('2027-03-20 10:00');
    ($this->invoice)($this->loyal, '500.000');
    ($this->invoice)($this->loyal, '300.000');
    $big = ($this->invoice)($this->company, '1000.000');
    ($this->invoice)($this->other, '150.000');
    app(CreateCreditNote::class)->handle($big, [(int) $big->lines()->value('id') => '400,000'], 'Geste commercial pour le client', $this->admin);

    CarbonImmutable::setTestNow('2027-04-02 10:00');
    $this->march = new StatisticsFilter(CarbonImmutable::parse('2027-03-01'), CarbonImmutable::parse('2027-03-01'));
});

afterEach(fn () => CarbonImmutable::setTestNow());

it('compte nouveaux clients, actifs, clients qui reviennent et entreprises (I-18)', function () {
    $stats = app(CustomersReport::class)->customers($this->march);

    expect($stats)->toBe([
        'new' => 1,            // Nadia, créée en mars, sans location
        'active' => 3,         // Amel, Société Alpha, Karim
        'returning' => 1,      // Amel avait loué en janvier
        'returning_rate' => '33.3',
        'individuals' => 2,
        'companies' => 1,
    ]);
});

it('classe les meilleurs clients par CA net des avoirs, avec le nom seulement (I-19)', function () {
    $rows = app(CustomersReport::class)->topCustomers($this->march);

    expect(array_map(fn ($row) => [$row['name'], $row['revenue']->toDecimalString(), $row['rentals']], $rows))->toBe([
        ['Amel Fidèle', '800.000', 2],
        ['Société Alpha', '600.000', 1],
        ['Karim Nouveau', '150.000', 1],
    ])->and(array_keys($rows[0]))->toBe(['customer_id', 'name', 'type', 'revenue', 'rentals']);
});

it('réserve l\'export nominatif au super admin, journalise l\'export et le refus, sans coordonnée (D83)', function () {
    $report = app(CustomersReport::class);

    expect(fn () => $report->exportTopCustomers($this->admin, $this->march))->toThrow(AuthorizationException::class);
    $refusal = Activity::query()->where('log_name', 'customer_access')->where('event', 'access_denied')->latest('id')->first();
    expect($refusal?->causer_id)->toBe($this->admin->id)
        ->and($refusal->properties['ability'])->toBe('statistics_top_customers_export');

    $file = $report->exportTopCustomers($this->superAdmin, $this->march);
    $reader = new Reader;
    $reader->open($file['path']);
    $cells = [];
    foreach ($reader->getSheetIterator() as $sheet) {
        foreach ($sheet->getRowIterator() as $row) {
            $cells[] = $row->toArray();
        }
    }
    $reader->close();
    @unlink($file['path']);

    expect($file['count'])->toBe(3)
        ->and($cells[0])->toBe(['Rang', 'Client', 'Type', 'CA HT (DT)', 'Locations'])
        ->and($cells[1])->toBe([1, 'Amel Fidèle', 'Particulier', '800.000', 2])
        ->and(json_encode($cells))->not->toContain('22 111 222')->not->toContain('example.test');

    $entry = Activity::query()->where('log_name', 'customer_access')->where('event', 'top_customers_exported')->latest('id')->first();
    expect($entry?->causer_id)->toBe($this->superAdmin->id)
        ->and($entry->properties['count'])->toBe(3)
        ->and($entry->properties['from'])->toBe('2027-03');
});

it('répartit les impayés par ancienneté et par agence (I-20)', function () {
    $unpaid = app(CustomersReport::class)->unpaid($this->march);

    // Factures validées le 20/03 : à échéance le jour même, 13 jours au 02/04 ; celle de janvier : plus de 60 jours.
    expect($unpaid['count'])->toBe(5)
        ->and($unpaid['buckets']['0-30 jours']['count'])->toBe(4)
        ->and($unpaid['buckets']['61-90 jours']['count'])->toBe(1)
        ->and($unpaid['buckets']['61-90 jours']['amount']->toDecimalString())->toBe('239.000') // 200 + 38 TVA + 1 timbre
        ->and(array_map(fn ($row) => [$row['agency']->code, $row['count']], $unpaid['agencies']))->toBe([['SFX', 4], ['SOU', 1]]);

    expect(app(CustomersReport::class)->unpaid(new StatisticsFilter(CarbonImmutable::parse('2027-03-01'), CarbonImmutable::parse('2027-03-01'), agencyId: $this->sousse->id))['count'])->toBe(1);
});

it('additionne les retenues sur caution et le coût des sinistres, part non couverte comprise (I-21)', function () {
    $this->seed(PaymentMethodSeeder::class);
    $contract = Contract::query()->where('customer_id', $this->company->id)->first();
    $deposit = Deposit::query()->forceCreate([
        'agency_id' => $this->sfax->id, 'contract_id' => $contract->id, 'customer_id' => $this->company->id, 'amount_received' => '500.000',
        'currency' => 'TND', 'payment_method_id' => PaymentMethod::query()->value('id'), 'received_at' => '2027-03-08 09:00',
        'receipt_number' => 'CAU-TEST-1', 'receipt_sequence_key' => 'test', 'refunded_amount' => '0.000', 'retained_amount' => '180.000',
    ]);
    DepositMovement::query()->forceCreate(['deposit_id' => $deposit->id, 'type' => 'retention', 'amount' => '180.000', 'reason' => 'Rayure', 'created_at' => '2027-03-10 10:00']);
    DepositMovement::query()->forceCreate(['deposit_id' => $deposit->id, 'type' => 'refund', 'amount' => '320.000', 'created_at' => '2027-03-10 10:00']);

    $incident = fn (string $occurred, ?string $estimated, ?string $indemnified) => Incident::query()->forceCreate([
        'number' => 'SIN-'.uniqid(), 'vehicle_id' => $this->vehicle->id, 'agency_id' => $this->sfax->id, 'occurred_at' => $occurred,
        'description' => 'Choc', 'estimated_amount' => $estimated, 'indemnified_amount' => $indemnified, 'status' => IncidentStatus::Open,
    ]);
    $incident('2027-03-11 10:00', '2000.000', '1500.000');
    $incident('2027-03-25 10:00', '300.000', '450.000'); // sur-indemnisé : part non couverte nulle
    $incident('2027-02-11 10:00', '999.000', null);       // hors période

    $stats = app(CustomersReport::class)->depositsAndIncidents($this->march);

    expect($stats['retentions'])->toBe(1)
        ->and($stats['retained']->toDecimalString())->toBe('180.000')
        ->and($stats['incidents'])->toBe(2)
        ->and($stats['estimated']->toDecimalString())->toBe('2300.000')
        ->and($stats['indemnified']->toDecimalString())->toBe('1950.000')
        ->and($stats['uncovered']->toDecimalString())->toBe('500.000');
});

it('compte les retards de restitution et les échéances à venir (I-22)', function () {
    VehicleDocument::query()->create(['vehicle_id' => $this->vehicle->id, 'type' => VehicleDocumentType::Insurance, 'valid_from' => '2026-04-20', 'valid_until' => '2027-04-20', 'amount' => '900.000']);
    VehicleDocument::query()->create(['vehicle_id' => $this->vehicle->id, 'type' => VehicleDocumentType::TechnicalInspection, 'valid_from' => '2026-05-15', 'valid_until' => '2027-05-15']);
    MaintenancePlan::query()->create(['vehicle_id' => $this->vehicle->id, 'label' => 'Vidange', 'interval_months' => 6, 'last_done_on' => '2026-09-01', 'last_done_mileage' => 1000, 'active' => true]);
    $lessor = Supplier::query()->create(['type' => 'leasing_company', 'name' => 'Leasing fictif', 'is_active' => true]);
    app(SaveFinancing::class)->handle($this->vehicle, null, [
        'type' => 'leasing', 'supplier_id' => $lessor->id, 'reference' => 'LS-1', 'starts_on' => '2024-04-15', 'first_due_on' => '2024-05-15',
        'ends_on' => '2027-04-15', 'monthly_amount_excl_tax' => '1 000,000', 'monthly_amount_incl_tax' => '1 190,000',
    ], $this->admin);

    expect(app(CustomersReport::class)->lateAndDue($this->march, 30))->toBe([
        'late_returns' => 1,          // contrat de Karim, fin prévue le 30/03
        'insurance' => 1,             // 20/04
        'technical_inspection' => 0,  // 15/05 : au-delà de 30 jours
        'maintenance_overdue' => 1,   // dû le 01/03
        'leasing_ends' => 1,          // 15/04
    ]);
});
