<?php

use App\Domain\CustomerPortal\Booking\BookingOutcome;
use App\Domain\CustomerPortal\Booking\BookingResult;
use App\Domain\CustomerPortal\Catalogue\CatalogueAgency;
use App\Domain\CustomerPortal\Rentals\MyRentals;
use App\Enums\ContractStatus;
use App\Enums\InspectionType;
use App\Enums\ReservationStatus;
use App\Models\Agency;
use App\Models\Contract;
use App\Models\Customer;
use App\Models\CustomerAccount;
use App\Models\Deposit;
use App\Models\Inspection;
use App\Models\PaymentMethod;
use App\Models\Reservation;
use App\Models\Vehicle;
use App\Models\VehicleCategory;
use App\Settings\OnlineSettings;
use App\Support\Files\PrivateFiles;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;

/*
 * Phase 11, lot L10 : « Mes locations » (C-Locations, L-13, L-14).
 * Scénario 18 sur le contrat et l'état des lieux : document d'un autre client, d'un compte
 * non rattaché ou adressé par l'identifiant ou le numéro : 404. Les factures, reçus de
 * caution et pièces suivront aux lots L12 et L4.
 */

uses(RefreshDatabase::class);

beforeEach(function () {
    CarbonImmutable::setTestNow('2027-03-12 10:00');
    Storage::fake(PrivateFiles::DISK);

    $settings = app(OnlineSettings::class);
    $settings->enabled = true;
    $settings->save();

    $this->sousse = Agency::factory()->create(['code' => 'SOU', 'name' => 'Sousse', 'city' => 'Sousse', 'phone' => '73 000 000', 'address' => 'Avenue Hédi Chaker, Sahloul']);
    $this->djerba = Agency::factory()->create(['code' => 'DJE', 'name' => 'Djerba', 'city' => 'Djerba']);
    $this->category = VehicleCategory::factory()->create(['code' => 'CIT', 'name' => 'Citadine']);

    $this->customer = Customer::factory()->create(['origin_agency_id' => $this->sousse->id]);
    $this->account = CustomerAccount::factory()->create(['name' => 'Amel Ben Salah', 'customer_id' => $this->customer->id, 'email_verified_at' => now()]);

    $this->other = Customer::factory()->create(['origin_agency_id' => $this->sousse->id]);
    $this->otherAccount = CustomerAccount::factory()->create(['customer_id' => $this->other->id, 'email_verified_at' => now()]);
});

afterEach(fn () => CarbonImmutable::setTestNow());

function rentalContract(Customer $customer, Agency $agency, ContractStatus $status, string $from, string $to, array $attributes = []): Contract
{
    // Compteur et non tirage au hasard : immatriculation et numéro uniques dans un même test.
    static $sequence = 0;
    $sequence++;

    $vehicle = Vehicle::factory()->create([
        'agency_id' => $agency->id, 'vehicle_category_id' => test()->category->id,
        'brand' => 'Peugeot', 'model' => '208', 'plate_number' => '214 TU '.(1000 + $sequence), 'color' => 'Gris',
    ]);

    return Contract::query()->withoutGlobalScopes()->create($attributes + [
        'number' => 'CTR-2027-'.str_pad((string) (50000 + $sequence), 5, '0', STR_PAD_LEFT), 'agency_id' => $agency->id,
        'return_agency_id' => $agency->id, 'vehicle_id' => $vehicle->id, 'vehicle_category_id' => $vehicle->vehicle_category_id,
        'customer_id' => $customer->id, 'starts_at' => $from, 'ends_at' => $to,
        'departed_at' => $status === ContractStatus::Draft ? null : $from, 'status' => $status, 'mileage_policy' => Contract::MILEAGE_UNLIMITED,
        'fuel_policy' => Contract::FUEL_SAME_LEVEL, 'daily_rate_amount' => '100.000', 'rental_amount' => '300.000',
        'options_amount' => '0.000', 'total_amount' => '300.000', 'quote' => [], 'deposit_expected_amount' => '800.000',
    ]);
}

function rentalReservation(Customer $customer, ReservationStatus $status, string $from, string $to): Reservation
{
    return Reservation::query()->withoutGlobalScopes()->create([
        'number' => 'RES-2027-'.str_pad((string) random_int(1, 99999), 5, '0', STR_PAD_LEFT), 'agency_id' => test()->sousse->id,
        'return_agency_id' => test()->sousse->id, 'customer_id' => $customer->id, 'vehicle_category_id' => test()->category->id,
        'starts_at' => $from, 'ends_at' => $to, 'status' => $status, 'channel' => 'online', 'quote' => [],
        'estimated_total_amount' => '285.000', 'discount_amount' => '0.000',
        'expires_at' => $status === ReservationStatus::Pending ? '2027-03-13 10:00' : null,
    ]);
}

function signedDeparture(Contract $contract): Inspection
{
    $path = "inspections/{$contract->id}/etat-des-lieux-departure-signe.pdf";
    Storage::disk(PrivateFiles::DISK)->put($path, "%PDF-1.4\n% état des lieux signé\n");

    return Inspection::query()->create([
        'contract_id' => $contract->id, 'type' => InspectionType::Departure, 'mileage' => 42000, 'fuel_eighths' => 8,
        'validated_at' => $contract->starts_at, 'signed_pdf_path' => $path, 'signed_pdf_sha256' => str_repeat('a', 64),
    ]);
}

function rentalsPage(CustomerAccount $account, ?string $tab = null)
{
    return test()->actingAs($account, 'customer')->get(route('client.rentals', $tab === null ? [] : ['onglet' => $tab]));
}

// --- Onglets (L-13) ---------------------------------------------------------------

it('range réservations et locations du client dans les trois onglets', function () {
    $current = rentalContract($this->customer, $this->sousse, ContractStatus::Active, '2027-03-10 09:00', '2027-03-15 18:00');
    $pending = rentalReservation($this->customer, ReservationStatus::Pending, '2027-04-01 10:00', '2027-04-04 10:00');
    $confirmed = rentalReservation($this->customer, ReservationStatus::Confirmed, '2027-03-20 10:00', '2027-03-22 10:00');
    $returned = rentalContract($this->customer, $this->sousse, ContractStatus::Closed, '2027-01-05 09:00', '2027-01-08 09:00');
    $cancelled = rentalReservation($this->customer, ReservationStatus::Cancelled, '2027-02-01 10:00', '2027-02-03 10:00');
    rentalReservation($this->customer, ReservationStatus::Draft, '2027-05-01 10:00', '2027-05-03 10:00');
    rentalContract($this->customer, $this->sousse, ContractStatus::Cancelled, '2027-02-10 09:00', '2027-02-12 09:00');

    $this->actingAs($this->account, 'customer');
    $overview = app(MyRentals::class)->overview();

    expect(array_map(fn ($c) => $c->number, $overview->current))->toBe([$current->number])
        ->and(array_map(fn ($c) => $c->number, $overview->upcoming))->toBe([$confirmed->number, $pending->number])
        ->and(array_map(fn ($c) => $c->number, $overview->past))->toBe([$cancelled->number, $returned->number])
        ->and($overview->defaultTab())->toBe(MyRentals::TAB_CURRENT);

    rentalsPage($this->account)->assertOk()
        ->assertSee('Mes locations')
        ->assertSee($current->number)
        ->assertSee('Peugeot 208')
        ->assertSee('Retour dans 3 jours, à l&#039;agence de Sousse.', false)
        ->assertSee('Agence de Sousse')
        ->assertSee('Avenue Hédi Chaker, Sahloul')
        ->assertSee('href="tel:73000000"', false)
        ->assertDontSee($pending->number);

    rentalsPage($this->account, MyRentals::TAB_UPCOMING)->assertOk()
        ->assertSee($pending->number)->assertSee($confirmed->number)
        ->assertSee('Citadine ou similaire')
        ->assertSee('En attente')
        ->assertSee('la demande expire')
        ->assertDontSee($current->number);

    rentalsPage($this->account, MyRentals::TAB_PAST)->assertOk()
        ->assertSee($returned->number)->assertSee($cancelled->number)
        ->assertSee('Clôturé')->assertSee('Annulée');
});

it('ouvre sur l\'onglet utile et propose de réserver quand rien n\'est en cours', function () {
    rentalsPage($this->account)->assertOk()
        ->assertSee('Aucune location en cours')
        ->assertSee(route('client.home'), false);

    $next = rentalReservation($this->customer, ReservationStatus::Confirmed, '2027-03-20 10:00', '2027-03-22 10:00');

    rentalsPage($this->account)->assertOk()->assertSee($next->number)->assertSee('aria-current="page"', false);
    rentalsPage($this->account, 'inconnu')->assertOk()->assertSee($next->number);
});

it('calcule côté serveur la progression et la note de retour', function () {
    $this->actingAs($this->account, 'customer');
    rentalContract($this->customer, $this->sousse, ContractStatus::Active, '2027-03-10 10:00', '2027-03-14 10:00', ['return_agency_id' => $this->djerba->id]);

    $card = app(MyRentals::class)->overview()->current[0];

    expect($card->progressPercent)->toBe(50)
        ->and($card->returnNote)->toBe('Retour dans 2 jours, à l\'agence de Djerba.')
        ->and($card->returnAgency->city)->toBe('Djerba');

    CarbonImmutable::setTestNow('2027-03-14 08:00');
    expect(app(MyRentals::class)->overview()->current[0]->returnNote)->toBe('Retour aujourd\'hui à 10:00, à l\'agence de Djerba.');

    CarbonImmutable::setTestNow('2027-03-14 12:00');
    expect(app(MyRentals::class)->overview()->current[0])
        ->progressPercent->toBe(100)
        ->returnNote->toStartWith('Retour prévu dépassé');
});

it('affiche la caution versée de la location en cours', function () {
    $contract = rentalContract($this->customer, $this->sousse, ContractStatus::Active, '2027-03-10 09:00', '2027-03-15 18:00');
    Deposit::query()->withoutGlobalScopes()->forceCreate([
        'agency_id' => $this->sousse->id, 'contract_id' => $contract->id, 'customer_id' => $this->customer->id,
        'amount_received' => '800.000', 'currency' => 'TND', 'payment_method_id' => PaymentMethod::query()->firstOrCreate(['code' => 'cash'], ['name' => 'Espèces', 'requires_reference' => false, 'is_active' => true])->id,
        'received_at' => '2027-03-10 09:00', 'receipt_number' => 'CAU-2027-00001', 'receipt_sequence_key' => 'CAU-2027',
    ]);

    rentalsPage($this->account)->assertOk()->assertSee('Caution de 800,000 DT versée le 10/03/2027');
});

it('n\'affiche rien d\'un autre client ni à un compte non rattaché (RG-19)', function () {
    $mine = rentalContract($this->customer, $this->sousse, ContractStatus::Active, '2027-03-10 09:00', '2027-03-15 18:00');
    $theirs = rentalContract($this->other, $this->sousse, ContractStatus::Active, '2027-03-11 09:00', '2027-03-16 18:00');

    rentalsPage($this->account)->assertSee($mine->number)->assertDontSee($theirs->number);

    $unlinked = CustomerAccount::factory()->create(['email_verified_at' => now()]);
    rentalsPage($unlinked)->assertOk()->assertSee('Aucune location en cours')->assertDontSee($mine->number)->assertDontSee($theirs->number);

    $this->account->forceFill(['status' => 'closed'])->save();
    $this->actingAs($this->account, 'customer');
    expect(app(MyRentals::class)->overview()->current)->toBe([]);
});

it('exige la connexion', function () {
    $this->get(route('client.rentals'))->assertRedirect(route('client.login'));
});

// --- Documents (L-14) et scénario 18 -------------------------------------------------

it('remet le contrat et l\'état des lieux de départ signé à leur titulaire', function () {
    $contract = rentalContract($this->customer, $this->sousse, ContractStatus::Active, '2027-03-10 09:00', '2027-03-15 18:00');
    signedDeparture($contract);

    rentalsPage($this->account)->assertOk()
        ->assertSee(route('client.rentals.contract', ['rental' => $contract->ulid]), false)
        ->assertSee(route('client.rentals.inspection', ['rental' => $contract->ulid]), false)
        ->assertDontSee('/'.$contract->id.'/', false);

    $pdf = $this->actingAs($this->account, 'customer')->get(route('client.rentals.contract', ['rental' => $contract->ulid]));
    $pdf->assertOk()->assertHeader('Content-Type', 'application/pdf')->assertHeader('Cache-Control', 'max-age=0, no-store, private');
    expect($pdf->getContent())->toStartWith('%PDF')
        ->and($pdf->headers->get('Content-Disposition'))->toContain("contrat-{$contract->number}.pdf");

    $this->actingAs($this->account, 'customer')->get(route('client.rentals.inspection', ['rental' => $contract->ulid]))
        ->assertOk()->assertDownload();
});

it('ne remet ni contrat avant le départ ni état des lieux non signé', function () {
    $draft = rentalContract($this->customer, $this->sousse, ContractStatus::Draft, '2027-03-12 09:00', '2027-03-15 18:00');
    $active = rentalContract($this->customer, $this->sousse, ContractStatus::Active, '2027-03-10 09:00', '2027-03-15 18:00');
    Inspection::query()->create(['contract_id' => $active->id, 'type' => InspectionType::Departure, 'mileage' => 42000, 'fuel_eighths' => 8]);
    $this->actingAs($this->account, 'customer');

    $cards = collect(app(MyRentals::class)->overview()->current)->keyBy('number');

    expect($cards[$draft->number])->hasContractPdf->toBeFalse()->returnNote->toBe('Départ en préparation à l\'agence de Sousse.')
        ->and($cards[$active->number])->hasContractPdf->toBeTrue()->hasDepartureInspection->toBeFalse();

    $this->actingAs($this->account, 'customer')->get(route('client.rentals.contract', ['rental' => $draft->ulid]))->assertNotFound();
    $this->actingAs($this->account, 'customer')->get(route('client.rentals.inspection', ['rental' => $active->ulid]))->assertNotFound();
});

it('renvoie 404 pour le document d\'un autre client, d\'un compte non rattaché ou deviné (scénario 18)', function (string $document) {
    $route = "client.rentals.{$document}";
    $theirs = rentalContract($this->other, $this->sousse, ContractStatus::Active, '2027-03-10 09:00', '2027-03-15 18:00');
    signedDeparture($theirs);

    // Le titulaire l'obtient : le refus des autres ne vient pas d'un document absent.
    $this->actingAs($this->otherAccount, 'customer')->get(route($route, ['rental' => $theirs->ulid]))->assertOk();

    $this->actingAs($this->account, 'customer')->get(route($route, ['rental' => $theirs->ulid]))->assertNotFound();
    $this->actingAs($this->account, 'customer')->get(route($route, ['rental' => strtoupper($theirs->ulid)]))->assertNotFound();

    $unlinked = CustomerAccount::factory()->create(['email_verified_at' => now()]);
    $this->actingAs($unlinked, 'customer')->get(route($route, ['rental' => $theirs->ulid]))->assertNotFound();

    // Identifiant ou numéro à la place de l'ULID : aucune route ne répond.
    $path = $document === 'contract' ? 'contrat' : 'etat-des-lieux-depart';
    $this->actingAs($this->otherAccount, 'customer')->get(clientPath("/compte/locations/{$theirs->id}/{$path}"))->assertNotFound();
    $this->actingAs($this->otherAccount, 'customer')->get(clientPath("/compte/locations/{$theirs->number}/{$path}"))->assertNotFound();

    auth('customer')->logout();
    $this->get(route($route, ['rental' => $theirs->ulid]))->assertRedirect(route('client.login'));
})->with(['contract', 'inspection']);

it('donne à chaque contrat un identifiant public unique, y compris aux contrats existants', function () {
    $a = rentalContract($this->customer, $this->sousse, ContractStatus::Closed, '2027-01-05 09:00', '2027-01-08 09:00');
    $b = rentalContract($this->customer, $this->sousse, ContractStatus::Closed, '2027-01-10 09:00', '2027-01-12 09:00');

    expect($a->ulid)->toMatch('/^[0-9a-z]{26}$/')->and($a->ulid)->not->toBe($b->ulid);
});

it('mène de la réservation en ligne à « Mes locations »', function () {
    $html = view('client.pages.booking-result', ['result' => new BookingResult(
        BookingOutcome::Pending,
        new CatalogueAgency('SOU', 'Sousse', 'Sousse'),
        'RES-2027-00001',
    )])->render();

    expect($html)->toContain('Voir mes locations')->toContain(route('client.rentals'));
});

function clientPath(string $path): string
{
    return rtrim(route('client.home'), '/').$path;
}
