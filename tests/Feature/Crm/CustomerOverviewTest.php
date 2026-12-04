<?php

use App\Domain\Billing\Cash\CashRegister;
use App\Domain\Billing\Deposits\DepositDesk;
use App\Domain\Crm\CustomerOverview;
use App\Domain\Crm\CustomerSearch;
use App\Enums\ContractStatus;
use App\Enums\InspectionType;
use App\Enums\InvoiceType;
use App\Enums\ReservationStatus;
use App\Filament\Resources\Contracts\ContractResource;
use App\Filament\Resources\Customers\CustomerResource;
use App\Models\Agency;
use App\Models\Company;
use App\Models\Contract;
use App\Models\Customer;
use App\Models\DamageFile;
use App\Models\Inspection;
use App\Models\InspectionDamage;
use App\Models\Invoice;
use App\Models\PaymentMethod;
use App\Models\Reservation;
use App\Models\Vehicle;
use App\Models\VehicleCategory;
use App\Settings\PricingSettings;
use App\Support\Authorization\Role;
use App\Support\Files\PrivateFiles;
use Carbon\CarbonImmutable;
use Database\Seeders\FiscalReferenceSeeder;
use Database\Seeders\PaymentMethodSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

uses(RefreshDatabase::class);

/*
 * Vue d'ensemble de la fiche client (phase 7, lot L4, K-02, BO-Client-Fiche, RG-13) :
 * chiffres (locations, CA 12 mois, impayés, retards, sinistres) et liste des réservations,
 * contrats et factures ; l'agence ne voit que ses agences, le super admin et l'admin tout.
 */

beforeEach(function () {
    CarbonImmutable::setTestNow('2027-03-10 09:00');

    $this->sfax = Agency::factory()->create(['code' => 'SFX', 'name' => 'Sfax']);
    $this->sousse = Agency::factory()->create(['code' => 'SOU', 'name' => 'Sousse']);
    $this->superAdmin = withTwoFactor(userWithProfile(Role::SuperAdmin));
    $this->admin = withTwoFactor(userWithProfile(Role::Admin));
    $this->agentSfax = userWithProfile(Role::AgencyUser, ['agency_id' => $this->sfax->id]);
    $this->agentSousse = userWithProfile(Role::AgencyUser, ['agency_id' => $this->sousse->id]);
    $this->category = VehicleCategory::factory()->create(['name' => 'SUV compact']);

    $this->customer = Customer::factory()->create([
        'first_name' => 'Nadia', 'last_name' => 'Chebbi', 'id_document_type' => 'cin', 'id_document_number' => '07123088',
        'origin_agency_id' => $this->sfax->id,
    ]);
});

afterEach(fn () => CarbonImmutable::setTestNow());

/**
 * @param  array<string, mixed>  $attributes
 */
function overviewContract(Agency $agency, string $number, array $attributes = []): Contract
{
    $vehicle = Vehicle::factory()->create(['agency_id' => $agency->id, 'vehicle_category_id' => test()->category->id, 'brand' => 'Kia', 'model' => 'Sportage']);

    return Contract::query()->withoutGlobalScopes()->create([
        'number' => $number, 'agency_id' => $agency->id, 'return_agency_id' => $agency->id, 'vehicle_id' => $vehicle->id,
        'vehicle_category_id' => $vehicle->vehicle_category_id, 'customer_id' => test()->customer->id,
        'starts_at' => '2027-01-03 09:00', 'ends_at' => '2027-01-08 09:00', 'departed_at' => '2027-01-03 09:00',
        'status' => ContractStatus::Closed, 'mileage_policy' => Contract::MILEAGE_UNLIMITED, 'fuel_policy' => Contract::FUEL_SAME_LEVEL,
        'daily_rate_amount' => '100.000', 'rental_amount' => '500.000', 'options_amount' => '0.000', 'total_amount' => '500.000',
        'quote' => [], 'deposit_expected_amount' => '500.000', ...$attributes,
    ]);
}

/**
 * Facture dans l'état voulu, posée directement : la validation et l'émission sont
 * couvertes par les tests de la phase 6.
 *
 * @param  array<string, mixed>  $state
 */
function overviewInvoice(Agency $agency, string $number, array $state = [], ?Contract $contract = null, InvoiceType $type = InvoiceType::Invoice, ?Invoice $credited = null): Invoice
{
    $invoice = Invoice::query()->withoutGlobalScopes()->create([
        'agency_id' => $agency->id, 'type' => $type, 'customer_id' => test()->customer->id, 'contract_id' => $contract?->id, 'credited_invoice_id' => $credited?->id,
    ]);

    DB::table('invoices')->where('id', $invoice->id)->update([
        'number' => $number, 'status' => 'issued', 'payment_status' => 'paid', 'validated_at' => '2027-01-08 10:00',
        'total_excl_tax_amount' => '500.000', 'total_due_amount' => '596.000', 'paid_amount' => '596.000', ...$state,
    ]);

    return $invoice->refresh();
}

function overviewReservation(Agency $agency, string $number, ReservationStatus $status = ReservationStatus::Confirmed): Reservation
{
    return Reservation::query()->withoutGlobalScopes()->create([
        'number' => $number, 'agency_id' => $agency->id, 'return_agency_id' => $agency->id, 'customer_id' => test()->customer->id,
        'vehicle_category_id' => test()->category->id, 'starts_at' => '2027-04-10 09:00', 'ends_at' => '2027-04-13 09:00',
        'status' => $status, 'channel' => 'counter', 'quote' => [], 'estimated_total_amount' => '540.000', 'discount_amount' => '0.000',
    ]);
}

function overviewDamage(Contract $contract): void
{
    $inspection = Inspection::query()->create(['contract_id' => $contract->id, 'type' => InspectionType::Return, 'mileage' => 42000, 'fuel_eighths' => 8]);
    $damage = InspectionDamage::query()->create(['inspection_id' => $inspection->id, 'zone' => 'rear_bumper', 'x' => '10.00', 'y' => '40.00', 'description' => 'Pare-chocs rayé', 'severity' => 'minor', 'is_new' => true]);
    DamageFile::query()->create(['contract_id' => $contract->id, 'inspection_damage_id' => $damage->id, 'status' => DamageFile::OPEN]);
}

function overviewPage(): string
{
    return CustomerResource::getUrl('view', ['record' => test()->customer]);
}

// --- Chiffres --------------------------------------------------------------------

it('calcule les chiffres de la fiche : locations, CA 12 mois net des avoirs, impayés, retards, sinistres', function () {
    $tolerance = app(PricingSettings::class)->late_tolerance_minutes;

    $onTime = overviewContract($this->sfax, 'CTR-2027-00001', ['returned_at' => CarbonImmutable::parse('2027-01-08 09:00')->addMinutes($tolerance)]);
    $late = overviewContract($this->sfax, 'CTR-2027-00002', ['returned_at' => CarbonImmutable::parse('2027-01-08 09:00')->addMinutes($tolerance + 1)]);
    overviewContract($this->sfax, 'CTR-2027-00003', ['status' => ContractStatus::Active, 'starts_at' => '2027-03-05 09:00', 'ends_at' => '2027-03-09 09:00', 'returned_at' => null]);
    overviewContract($this->sfax, 'CTR-2027-00004', ['status' => ContractStatus::Cancelled]);
    overviewDamage($late);

    $paid = overviewInvoice($this->sfax, 'FA-2027-000001', [], $onTime);
    overviewInvoice($this->sfax, 'FA-2027-000002', ['payment_status' => 'partially_paid', 'paid_amount' => '96.000', 'total_excl_tax_amount' => '300.000'], $late);
    overviewInvoice($this->sfax, 'AV-2027-000001', ['total_excl_tax_amount' => '100.000', 'total_due_amount' => '119.000', 'paid_amount' => '0.000'], $onTime, InvoiceType::CreditNote, $paid);
    overviewInvoice($this->sfax, 'FA-2026-000009', ['validated_at' => '2026-03-09 10:00', 'total_excl_tax_amount' => '9999.000']);
    overviewInvoice($this->sfax, 'FA-2027-000003', ['status' => 'cancelled', 'total_excl_tax_amount' => '7777.000']);

    $figures = app(CustomerOverview::class)->figures($this->customer, $this->superAdmin);

    expect($figures['rentals'])->toBe(3)
        ->and($figures['revenue']->toDecimalString())->toBe('700.000')
        ->and($figures['unpaid']->toDecimalString())->toBe('500.000')
        ->and($figures['late'])->toBe(2)
        ->and($figures['damages'])->toBe(1)
        ->and($figures['scoped'])->toBeFalse();
});

it('limite les chiffres de l\'agence à ses agences ; le super admin et l\'admin voient les 4 agences (RG-13)', function () {
    $sfax = overviewContract($this->sfax, 'CTR-2027-00001');
    $sousse = overviewContract($this->sousse, 'CTR-2027-00002');
    overviewDamage($sfax);
    overviewInvoice($this->sfax, 'FA-2027-000001', ['payment_status' => 'unpaid', 'paid_amount' => '0.000'], $sfax);
    overviewInvoice($this->sousse, 'FA-2027-000002', ['total_excl_tax_amount' => '200.000'], $sousse);

    $overview = app(CustomerOverview::class);
    $forSousse = $overview->figures($this->customer, $this->agentSousse);

    expect($forSousse['rentals'])->toBe(1)
        ->and($forSousse['revenue']->toDecimalString())->toBe('200.000')
        ->and($forSousse['unpaid']->isZero())->toBeTrue()
        ->and($forSousse['damages'])->toBe(0)
        ->and($forSousse['scoped'])->toBeTrue();

    foreach ([$this->superAdmin, $this->admin] as $headOffice) {
        $all = $overview->figures($this->customer, $headOffice);

        expect($all['rentals'])->toBe(2)
            ->and($all['revenue']->toDecimalString())->toBe('700.000')
            ->and($all['unpaid']->toDecimalString())->toBe('596.000')
            ->and($all['damages'])->toBe(1);
    }
});

// --- Documents -------------------------------------------------------------------

it('liste réservations, contrats et factures du plus récent au plus ancien, avec factures, cautions et sinistres du contrat', function () {
    $contract = overviewContract($this->sfax, 'CTR-2027-00001', ['returned_at' => '2027-01-10 09:00']);
    overviewDamage($contract);
    overviewInvoice($this->sfax, 'FA-2027-000001', [], $contract);
    overviewInvoice($this->sfax, 'FA-2027-000002', ['validated_at' => '2027-02-01 10:00', 'total_due_amount' => '120.000']);
    overviewReservation($this->sfax, 'RES-2027-00001');
    overviewReservation($this->sfax, 'RES-2027-00002', ReservationStatus::Converted);

    $documents = app(CustomerOverview::class)->documents($this->customer, $this->superAdmin);

    expect($documents['total'])->toBe(3)
        ->and(array_column($documents['entries'], 'kind'))->toBe(['reservation', 'invoice', 'contract'])
        ->and($documents['entries'][0]['title'])->toBe('RES-2027-00001 · SUV compact')
        ->and($documents['entries'][0]['details'])->toBe('10/04 → 13/04/2027 · Sfax · 540,000 DT')
        ->and($documents['entries'][1]['details'])->toBe('01/02/2027 · Sfax · 120,000 DT')
        ->and($documents['entries'][2]['title'])->toBe('CTR-2027-00001 · Kia Sportage')
        ->and($documents['entries'][2]['details'])->toBe('03/01 → 08/01/2027 (retour le 10/01) · Sfax')
        ->and($documents['entries'][2]['notes'])->toBe(['FA-2027-000001 payée', '1 sinistre'])
        ->and($documents['entries'][2]['status']->label())->toBe('Clôturé');
});

it('ajoute la caution reçue au contrat', function () {
    Storage::fake(PrivateFiles::DISK);
    $this->seed(FiscalReferenceSeeder::class);
    $this->seed(PaymentMethodSeeder::class);
    PaymentMethod::query()->update(['is_active' => true]);
    Company::query()->forceCreate(['id' => Company::SINGLETON_ID, 'legal_name' => 'Aviator SARL', 'invoice_legal_mentions' => 'Mentions de test']);

    $contract = overviewContract($this->sfax, 'CTR-2027-00001', ['status' => ContractStatus::Active, 'starts_at' => '2027-03-10 09:00', 'ends_at' => '2027-03-13 09:00']);
    app(CashRegister::class)->open($this->sfax, '0', $this->agentSfax);
    app(DepositDesk::class)->receive($contract, ['amount' => '500', 'payment_method_id' => PaymentMethod::query()->where('code', 'cash')->value('id')], $this->agentSfax);

    $entry = app(CustomerOverview::class)->documents($this->customer, $this->agentSfax)['entries'][0];

    expect($entry['notes'])->toBe(['caution 500,000 DT reçue'])
        ->and($entry['status']->label())->toBe('En cours');
});

it('ne montre à l\'agence que les documents de ses agences, et au super admin ceux des 4 agences (K-02, RG-13)', function () {
    $sfax = overviewContract($this->sfax, 'CTR-2027-00001');
    overviewInvoice($this->sfax, 'FA-2027-000001', [], $sfax);
    overviewContract($this->sousse, 'CTR-2027-00002', ['status' => ContractStatus::Active, 'starts_at' => '2027-03-09 09:00', 'ends_at' => '2027-03-12 09:00']);
    overviewReservation($this->sfax, 'RES-2027-00001');

    app(CustomerSearch::class)->search($this->agentSousse, 'id_document', '07123088');

    $this->actingAs($this->agentSousse)->get(overviewPage())
        ->assertOk()
        ->assertSee('Réservations, contrats et factures (K-02)')
        ->assertSee('CTR-2027-00002 · Kia Sportage')
        ->assertSee(ContractResource::getUrl('view', ['record' => Contract::query()->withoutGlobalScopes()->where('number', 'CTR-2027-00002')->sole()]), false)
        ->assertSee('Chiffres et documents de vos agences seulement (RG-13).')
        ->assertDontSee('CTR-2027-00001')
        ->assertDontSee('FA-2027-000001')
        ->assertDontSee('RES-2027-00001');

    $this->actingAs($this->superAdmin)->get(overviewPage())
        ->assertOk()
        ->assertSee('CTR-2027-00001 · Kia Sportage')
        ->assertSee('FA-2027-000001 payée')
        ->assertSee('CTR-2027-00002 · Kia Sportage')
        ->assertSee('RES-2027-00001 · SUV compact')
        ->assertDontSee('de vos agences seulement');
});

it('affiche un état vide quand le client n\'a aucun document dans l\'agence', function () {
    overviewContract($this->sfax, 'CTR-2027-00001');
    app(CustomerSearch::class)->search($this->agentSousse, 'id_document', '07123088');

    $this->actingAs($this->agentSousse)->get(overviewPage())
        ->assertOk()
        ->assertSee('Aucun document')
        ->assertSee('dans vos agences')
        ->assertDontSee('CTR-2027-00001');
});
