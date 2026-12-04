<?php

use App\Domain\Crm\Actions\CreateCounterCustomer;
use App\Domain\Crm\CustomerRecordAccess;
use App\Domain\Crm\CustomerSearch;
use App\Domain\Setup\Actions\UpdateSettings;
use App\Enums\ContractStatus;
use App\Enums\InvoiceType;
use App\Enums\ReservationStatus;
use App\Filament\Pages\Settings\CrmSettingsPage;
use App\Filament\Resources\Customers\CustomerResource;
use App\Models\Agency;
use App\Models\Contract;
use App\Models\Customer;
use App\Models\CustomerSearchGrant;
use App\Models\Invoice;
use App\Models\Reservation;
use App\Models\User;
use App\Models\Vehicle;
use App\Models\VehicleCategory;
use App\Settings\CrmSettings;
use App\Support\Authorization\Role;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Livewire\Livewire;
use Spatie\Activitylog\Models\Activity;

uses(RefreshDatabase::class);

/*
 * Accès à la fiche d'un client (phase 7, lot L1, D11, D60, Q64, RG-14) : super admin ;
 * sinon recherche exacte de moins de 8 h ou document actif dans l'agence ; sinon 404
 * et refus journalisé dans `customer_access`.
 */

beforeEach(function () {
    CarbonImmutable::setTestNow('2027-03-10 09:00');

    $this->sfax = Agency::factory()->create(['code' => 'SFX', 'name' => 'Sfax']);
    $this->sousse = Agency::factory()->create(['code' => 'SOU', 'name' => 'Sousse']);
    $this->superAdmin = withTwoFactor(userWithProfile(Role::SuperAdmin));
    $this->admin = withTwoFactor(userWithProfile(Role::Admin));
    $this->agentSfax = userWithProfile(Role::AgencyUser, ['agency_id' => $this->sfax->id]);
    $this->agentSousse = userWithProfile(Role::AgencyUser, ['agency_id' => $this->sousse->id]);
    $this->customer = Customer::factory()->create([
        'first_name' => 'Mohamed', 'last_name' => 'Ben Salah', 'phone' => '98 765 432', 'origin_agency_id' => $this->sfax->id,
    ]);
});

afterEach(fn () => CarbonImmutable::setTestNow());

function recordUrl(?Customer $customer = null): string
{
    return CustomerResource::getUrl('view', ['record' => $customer ?? test()->customer]);
}

function recordSearchPhone(User $user): void
{
    app(CustomerSearch::class)->search($user, 'phone', '+216 98 765 432');
}

function recordRefusals(): int
{
    return Activity::query()->where('log_name', 'customer_access')->where('event', 'access_denied')
        ->where('properties->ability', 'customer_record')->count();
}

function recordContract(Agency $agency, ContractStatus $status = ContractStatus::Active): Contract
{
    $vehicle = Vehicle::factory()->create(['agency_id' => $agency->id, 'vehicle_category_id' => VehicleCategory::factory()->create()->id]);

    return Contract::query()->withoutGlobalScopes()->create([
        'number' => 'CTR-2027-'.str_pad((string) random_int(1, 99999), 5, '0', STR_PAD_LEFT), 'agency_id' => $agency->id,
        'return_agency_id' => $agency->id, 'vehicle_id' => $vehicle->id, 'vehicle_category_id' => $vehicle->vehicle_category_id,
        'customer_id' => test()->customer->id, 'starts_at' => '2027-03-10 09:00', 'ends_at' => '2027-03-13 09:00',
        'departed_at' => '2027-03-10 09:00', 'status' => $status, 'mileage_policy' => Contract::MILEAGE_UNLIMITED,
        'fuel_policy' => Contract::FUEL_SAME_LEVEL, 'daily_rate_amount' => '100.000', 'rental_amount' => '300.000',
        'options_amount' => '0.000', 'total_amount' => '300.000', 'quote' => [], 'deposit_expected_amount' => '500.000',
    ]);
}

// --- Super admin ------------------------------------------------------------------

it('ouvre toutes les fiches au super admin, sans recherche ni autorisation', function () {
    $this->actingAs($this->superAdmin)->get(recordUrl())->assertOk()->assertSee('Mohamed Ben Salah');

    expect(app(CustomerRecordAccess::class)->via($this->superAdmin, $this->customer))->toBe(CustomerRecordAccess::VIA_ADDRESS_BOOK)
        ->and(CustomerSearchGrant::query()->count())->toBe(0);

    recordSearchPhone($this->superAdmin);

    expect(CustomerSearchGrant::query()->count())->toBe(0);
});

// --- Numéro deviné dans l'adresse ---------------------------------------------------

it('renvoie 404 et journalise le refus quand l\'admin ou l\'agence devine le numéro d\'une fiche (RG-14)', function (string $who) {
    $user = $this->{$who};

    $this->actingAs($user)->get(recordUrl())->assertNotFound()->assertDontSee('Mohamed');

    $refusal = Activity::query()->where('log_name', 'customer_access')->where('event', 'access_denied')->sole();

    expect($refusal->causer?->is($user))->toBeTrue()
        ->and($refusal->properties['ability'])->toBe('customer_record')
        ->and($refusal->properties['customer_id'])->toBe($this->customer->id)
        ->and($refusal->properties->toJson())->not->toContain('Ben Salah')
        ->and($refusal->properties->toJson())->not->toContain('98');
})->with(['admin', 'agentSfax']);

it('répond de la même façon pour un numéro inexistant et pour une fiche interdite', function () {
    $this->actingAs($this->agentSfax);

    $this->get(CustomerResource::getUrl('view', ['record' => 999999]))->assertNotFound();
    $this->get(recordUrl())->assertNotFound();
});

// --- Autorisation par recherche exacte ---------------------------------------------

it('ouvre la fiche pendant 8 h à l\'utilisateur qui a trouvé le client par une recherche exacte (D60)', function (string $who) {
    $user = $this->{$who};

    recordSearchPhone($user);

    $grant = CustomerSearchGrant::query()->sole();

    expect($grant->user_id)->toBe($user->id)
        ->and($grant->expires_at->equalTo(CarbonImmutable::parse('2027-03-10 17:00')))->toBeTrue();

    $this->actingAs($user)->get(recordUrl())->assertOk()->assertSee('Mohamed Ben Salah');

    CarbonImmutable::setTestNow('2027-03-10 16:59');
    $this->get(recordUrl())->assertOk();

    CarbonImmutable::setTestNow('2027-03-10 17:00');
    $this->get(recordUrl())->assertNotFound();

    expect(recordRefusals())->toBe(1);
})->with(['admin', 'agentSfax']);

it('n\'ouvre la fiche qu\'à l\'auteur de la recherche, pas à un autre utilisateur ni à une autre agence', function () {
    recordSearchPhone($this->agentSfax);

    $this->actingAs($this->agentSousse)->get(recordUrl())->assertNotFound();
    $this->actingAs($this->admin)->get(recordUrl())->assertNotFound();

    expect(recordRefusals())->toBe(2);
});

it('prolonge l\'autorisation à chaque nouvelle recherche, sans doubler la ligne', function () {
    recordSearchPhone($this->agentSfax);

    CarbonImmutable::setTestNow('2027-03-10 15:00');
    recordSearchPhone($this->agentSfax);

    $grant = CustomerSearchGrant::query()->sole();

    expect($grant->expires_at->equalTo(CarbonImmutable::parse('2027-03-10 23:00')))->toBeTrue();
});

it('n\'ouvre aucune fiche quand la recherche ne trouve rien, et pas les fiches non trouvées', function () {
    $other = Customer::factory()->create(['first_name' => 'Sami', 'last_name' => 'Trabelsi', 'phone' => '22 111 333', 'origin_agency_id' => $this->sfax->id]);

    app(CustomerSearch::class)->search($this->agentSfax, 'phone', '50 000 000');
    recordSearchPhone($this->agentSfax);

    expect(CustomerSearchGrant::query()->pluck('customer_id')->all())->toBe([$this->customer->id]);

    $this->actingAs($this->agentSfax)->get(recordUrl($other))->assertNotFound();
});

it('applique la durée réglée par le super admin (crm.search_grant_hours)', function () {
    app(UpdateSettings::class)->handle(app(CrmSettings::class), ['search_grant_hours' => '2'], $this->superAdmin);

    recordSearchPhone($this->agentSfax);

    expect(CustomerSearchGrant::query()->sole()->expires_at->equalTo(CarbonImmutable::parse('2027-03-10 11:00')))->toBeTrue();
});

it('ouvre la fiche créée ou retrouvée au comptoir à son auteur (D40, D60)', function () {
    $result = app(CreateCounterCustomer::class)->handle([
        'type' => 'individual', 'first_name' => 'Leila', 'last_name' => 'Gharbi', 'id_document_type' => 'cin', 'id_document_number' => '07654321',
    ], $this->agentSfax);

    $this->actingAs($this->agentSfax)->get(recordUrl($result['customer']))->assertOk();
    $this->actingAs($this->agentSousse)->get(recordUrl($result['customer']))->assertNotFound();

    $matched = app(CreateCounterCustomer::class)->handle([
        'type' => 'individual', 'first_name' => 'Leila', 'last_name' => 'Gharbi', 'id_document_type' => 'cin', 'id_document_number' => '07 654 321',
    ], $this->agentSousse);

    expect($matched['created'])->toBeFalse();
    $this->actingAs($this->agentSousse)->get(recordUrl($result['customer']))->assertOk();
});

// --- Document actif dans l'agence ---------------------------------------------------

it('ouvre la fiche à l\'agence qui a un contrat en cours pour ce client, pas aux autres agences', function () {
    recordContract($this->sfax);

    $this->actingAs($this->agentSfax)->get(recordUrl())->assertOk();
    $this->actingAs($this->agentSousse)->get(recordUrl())->assertNotFound();
    // L'admin agit sur toutes les agences : un document actif dans l'une d'elles suffit.
    $this->actingAs($this->admin)->get(recordUrl())->assertOk();

    expect(app(CustomerRecordAccess::class)->via($this->agentSfax, $this->customer))->toBe(CustomerRecordAccess::VIA_ACTIVE_DOCUMENT);
});

it('ne compte pas un contrat clos ou annulé comme document actif', function (ContractStatus $status) {
    recordContract($this->sfax, $status);

    $this->actingAs($this->agentSfax)->get(recordUrl())->assertNotFound();
})->with([ContractStatus::Closed, ContractStatus::Cancelled]);

it('compte une réservation ouverte, mais pas une réservation annulée', function (ReservationStatus $status, bool $allowed) {
    Reservation::query()->withoutGlobalScopes()->create([
        'number' => 'RES-2027-00001', 'agency_id' => $this->sfax->id, 'return_agency_id' => $this->sfax->id, 'customer_id' => $this->customer->id,
        'vehicle_category_id' => VehicleCategory::factory()->create()->id, 'starts_at' => '2027-04-10 09:00', 'ends_at' => '2027-04-13 09:00',
        'status' => $status, 'channel' => 'counter', 'quote' => [], 'estimated_total_amount' => '300.000', 'discount_amount' => '0.000',
    ]);

    expect(app(CustomerRecordAccess::class)->hasActiveDocument($this->agentSfax, $this->customer))->toBe($allowed)
        ->and(app(CustomerRecordAccess::class)->hasActiveDocument($this->agentSousse, $this->customer))->toBeFalse();
})->with([
    'confirmée' => [ReservationStatus::Confirmed, true],
    'en attente' => [ReservationStatus::Pending, true],
    'annulée' => [ReservationStatus::Cancelled, false],
    'transformée en contrat' => [ReservationStatus::Converted, false],
]);

it('compte une facture émise impayée, mais pas une facture payée ni un brouillon', function (string $status, string $paymentStatus, bool $allowed) {
    $invoice = Invoice::query()->withoutGlobalScopes()->create(['agency_id' => $this->sfax->id, 'type' => InvoiceType::Invoice, 'customer_id' => $this->customer->id]);
    // État posé directement : l'émission complète est couverte par les tests de la phase 6.
    DB::table('invoices')->where('id', $invoice->id)->update(['status' => $status, 'payment_status' => $paymentStatus]);

    expect(app(CustomerRecordAccess::class)->hasActiveDocument($this->agentSfax, $this->customer))->toBe($allowed)
        ->and(app(CustomerRecordAccess::class)->hasActiveDocument($this->agentSousse, $this->customer))->toBeFalse();
})->with([
    'émise, impayée' => ['issued', 'unpaid', true],
    'émise, partiellement payée' => ['issued', 'partially_paid', true],
    'émise, payée' => ['issued', 'paid', false],
    'brouillon' => ['draft', 'unpaid', false],
    'annulée' => ['cancelled', 'unpaid', false],
]);

// --- Policy et réglage ----------------------------------------------------------------

it('expose la décision par la policy : refus en « introuvable »', function () {
    $response = $this->agentSfax->can('view', $this->customer);
    $inspect = Gate::forUser($this->agentSfax)->inspect('view', $this->customer);

    expect($response)->toBeFalse()
        ->and($inspect->status())->toBe(404);
});

it('règle la durée d\'accès depuis la page « Relation client », réservée au super admin', function () {
    $this->actingAs($this->admin)->get(CrmSettingsPage::getUrl())->assertForbidden();

    $this->actingAs($this->superAdmin);

    Livewire::test(CrmSettingsPage::class)
        ->assertSchemaStateSet(['search_grant_hours' => 8, 'inactive_months' => 6, 'loyal_min_rentals' => 3])
        ->fillForm(['search_grant_hours' => '12'])
        ->call('save')
        ->assertHasNoFormErrors();

    expect(app(CrmSettings::class)->refresh()->search_grant_hours)->toBe(12);

    Livewire::test(CrmSettingsPage::class)->fillForm(['search_grant_hours' => '0'])->call('save')->assertHasFormErrors(['search_grant_hours']);
});
