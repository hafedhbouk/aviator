<?php

use App\Domain\Availability\Actions\SaveReservation;
use App\Domain\Availability\Exceptions\VehicleUnavailable;
use App\Domain\CustomerPortal\Rentals\ExtensionRequests;
use App\Domain\Rental\Actions\OpenContract;
use App\Domain\Rental\Actions\RecordInspection;
use App\Domain\Rental\Actions\ReviewCustomerRequest;
use App\Domain\Rental\Actions\SaveContractDriver;
use App\Domain\Rental\Actions\StartRental;
use App\Domain\Rental\Exceptions\ContractException;
use App\Domain\Setup\Actions\SaveRatePlan;
use App\Domain\Setup\Actions\SaveSeason;
use App\Enums\CustomerRequestStatus;
use App\Enums\CustomerRequestType;
use App\Enums\InspectionType;
use App\Filament\Pages\Today\TodayBoard;
use App\Filament\Resources\Contracts\Pages\ViewContract;
use App\Models\Agency;
use App\Models\Contract;
use App\Models\Customer;
use App\Models\CustomerAccount;
use App\Models\CustomerRequest;
use App\Models\Vehicle;
use App\Models\VehicleCategory;
use App\Models\VehicleDocument;
use App\Notifications\Client\ReservationUpdateNotification;
use App\Notifications\CustomerRequestNotification;
use App\Settings\OnlineSettings;
use App\Support\Authorization\Role;
use App\Support\Files\PrivateFiles;
use App\Support\Sequences\SequenceAllocator;
use Carbon\CarbonImmutable;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;

/*
 * Phase 11, lot L11 : demande de prolongation depuis l'espace client (L-15, D116).
 * Contrat parti le 10/03/2027 09:00, retour prévu le 13/03 09:00, 100 DT par jour, délai de
 * préparation de 60 min. Dates proposées : +1, +2, +3, +7 jours. Une réservation du même
 * véhicule le 15/03 de 12:00 à 18:00 rend +3 et +7 indisponibles.
 */

uses(RefreshDatabase::class);

beforeEach(function () {
    customersFoundByAllUsers();
    Filament::setCurrentPanel(Filament::getPanel('admin'));
    Notification::fake();
    CarbonImmutable::setTestNow('2027-03-10 09:00');
    Storage::fake(PrivateFiles::DISK);

    $settings = app(OnlineSettings::class);
    $settings->enabled = true;
    $settings->save();

    $admin = withTwoFactor(userWithProfile(Role::Admin));
    $this->sfax = Agency::factory()->create(['code' => 'SFX', 'name' => 'Sfax', 'city' => 'Sfax']);
    $this->sousse = Agency::factory()->create(['code' => 'SOU', 'name' => 'Sousse', 'city' => 'Sousse']);
    $this->agent = userWithProfile(Role::AgencyUser, ['agency_id' => $this->sfax->id]);
    $this->agentSousse = userWithProfile(Role::AgencyUser, ['agency_id' => $this->sousse->id]);

    $this->category = VehicleCategory::factory()->create(['code' => 'CIT', 'name' => 'Citadine']);
    $season = app(SaveSeason::class)->handle(null, ['name' => 'Année 2027', 'starts_on' => '2027-01-01', 'ends_on' => '2027-12-31'], $admin);
    app(SaveRatePlan::class)->handle(null, [
        'vehicle_category_id' => $this->category->id, 'season_id' => $season->id, 'agency_id' => null,
        'valid_from' => '2027-01-01', 'valid_to' => null, 'is_active' => true,
        'lines' => [['min_days' => 1, 'max_days' => null, 'daily_amount' => '100,000']],
    ], $admin);

    $this->vehicle = Vehicle::factory()->create(['agency_id' => $this->sfax->id, 'vehicle_category_id' => $this->category->id, 'mileage' => 42000])->refresh();
    foreach (['insurance', 'technical_inspection'] as $type) {
        VehicleDocument::query()->create(['vehicle_id' => $this->vehicle->id, 'type' => $type, 'valid_from' => '2027-01-01', 'valid_until' => '2027-12-31']);
    }

    $this->customer = Customer::factory()->create(['origin_agency_id' => $this->sfax->id]);
    $this->account = CustomerAccount::factory()->create(['customer_id' => $this->customer->id, 'email_verified_at' => now()]);
    app(SequenceAllocator::class)->prepare(OpenContract::sequence());

    $this->contract = extActiveContract();
    extCompetingReservation('2027-03-15 12:00', '2027-03-15 18:00');
});

afterEach(fn () => CarbonImmutable::setTestNow());

function extActiveContract(): Contract
{
    $contract = app(OpenContract::class)->atCounter([
        'customer_id' => test()->customer->id, 'agency_id' => test()->sfax->id, 'vehicle_id' => test()->vehicle->id,
        'starts_at' => '2027-03-10 09:00', 'ends_at' => '2027-03-13 09:00', 'options' => [],
    ], test()->agent);
    app(SaveContractDriver::class)->handle($contract, [
        'first_name' => 'Amel', 'last_name' => 'Trabelsi', 'license_number' => '12/345678',
        'birth_date' => '1990-01-15', 'license_issued_on' => '2010-01-15', 'license_expires_on' => '2032-01-15', 'is_primary' => true,
    ], test()->agent);

    $record = app(RecordInspection::class);
    $inspection = $record->open($contract, InspectionType::Departure, test()->agent);
    $record->update($inspection, ['mileage' => 42100, 'fuel_eighths' => 8], test()->agent);
    $image = imagecreatetruecolor(200, 80);
    imagefill($image, 0, 0, (int) imagecolorallocate($image, 255, 255, 255));
    imageline($image, 5, 70, 190, 10, (int) imagecolorallocate($image, 0, 0, 0));
    ob_start();
    imagepng($image);
    $record->sign($inspection, 'data:image/png;base64,'.base64_encode((string) ob_get_clean()), test()->agent);

    return app(StartRental::class)->handle($contract, test()->agent);
}

function extCompetingReservation(string $from, string $to): mixed
{
    return app(SaveReservation::class)->handle(null, [
        'customer_id' => Customer::factory()->create(['origin_agency_id' => test()->sfax->id])->id, 'agency_id' => test()->sfax->id,
        'vehicle_category_id' => test()->category->id, 'vehicle_id' => test()->vehicle->id, 'starts_at' => $from, 'ends_at' => $to,
    ], test()->agent);
}

function extRequest(string $value = '2027-03-14T09:00'): CustomerRequest
{
    test()->actingAs(test()->account, 'customer');

    return app(ExtensionRequests::class)->request(test()->account, test()->contract->ulid, $value);
}

function extOpenRequest(): CustomerRequest
{
    return CustomerRequest::query()->withoutGlobalScopes()->sole();
}

// --- Espace client ------------------------------------------------------------------

it('propose des dates de retour avec la disponibilité du véhicule, lue par le serveur', function () {
    $this->actingAs($this->account, 'customer');
    $form = app(ExtensionRequests::class)->form($this->contract->ulid);

    expect(array_map(fn ($c) => [$c->value, $c->addedDays, $c->available], $form->choices))->toBe([
        ['2027-03-14T09:00', 1, true],
        ['2027-03-15T09:00', 2, true],
        ['2027-03-16T09:00', 3, false],
        ['2027-03-20T09:00', 7, false],
    ]);

    $this->get(route('client.rentals'))->assertOk()
        ->assertSee('Demander une prolongation')
        ->assertSee(route('client.rentals.extension', ['rental' => $this->contract->ulid]), false);

    $this->get(route('client.rentals.extension', ['rental' => $this->contract->ulid]))->assertOk()
        ->assertSee('Prolonger ma location')
        ->assertSee('● disponible')->assertSee('■ indisponible')
        ->assertSee('value="2027-03-16T09:00"', false)
        ->assertSee("Le complément est calculé par l'agence", false);
});

it('envoie la demande à l\'agence du contrat et la montre en cours au client', function () {
    $this->actingAs($this->account, 'customer')
        ->post(route('client.rentals.extension.store', ['rental' => $this->contract->ulid]), ['retour' => '2027-03-15T09:00'])
        ->assertRedirect(route('client.rentals', ['onglet' => 'en-cours']));

    $request = extOpenRequest();
    expect($request)
        ->type->toBe(CustomerRequestType::Extension)
        ->status->toBe(CustomerRequestStatus::Open)
        ->agency_id->toBe($this->sfax->id)
        ->contract_id->toBe($this->contract->id)
        ->customer_account_id->toBe($this->account->id)
        ->and($request->requestedEndsAt()?->equalTo(CarbonImmutable::parse('2027-03-15 09:00')))->toBeTrue()
        // Aucune prolongation tant que l'agence n'a pas décidé (D116).
        ->and($this->contract->fresh()?->ends_at->equalTo(CarbonImmutable::parse('2027-03-13 09:00')))->toBeTrue();

    Notification::assertSentTo($this->account, ReservationUpdateNotification::class,
        fn ($n) => $n->event === ReservationUpdateNotification::EXTENSION_REQUESTED && $n->reservationNumber === $this->contract->number);
    Notification::assertSentTo($this->agent, CustomerRequestNotification::class, fn ($n) => $n->contractId === $this->contract->id);
    Notification::assertNotSentTo($this->agentSousse, CustomerRequestNotification::class);

    $this->get(route('client.rentals'))->assertOk()
        ->assertSee('Demande de prolongation envoyée')
        ->assertSee("Prolongation jusqu'au 15/03/2027 09:00", false)
        ->assertDontSee('Demander une prolongation');

    // Une seule demande ouverte par location.
    $this->get(route('client.rentals.extension', ['rental' => $this->contract->ulid]))->assertOk()->assertSee('demandée');
    expect(fn () => extRequest('2027-03-14T09:00'))->toThrow(ValidationException::class, 'déjà en cours');
    expect(CustomerRequest::query()->withoutGlobalScopes()->count())->toBe(1);
});

it('refuse une date indisponible ou non proposée, sans demande', function (string $value, string $message) {
    $this->actingAs($this->account, 'customer')
        ->from(route('client.rentals.extension', ['rental' => $this->contract->ulid]))
        ->post(route('client.rentals.extension.store', ['rental' => $this->contract->ulid]), ['retour' => $value])
        ->assertRedirect(route('client.rentals.extension', ['rental' => $this->contract->ulid]))
        ->assertSessionHasErrors(['retour' => $message]);

    expect(CustomerRequest::query()->withoutGlobalScopes()->count())->toBe(0);
    Notification::assertNothingSentTo($this->agent);
})->with([
    'indisponible' => ['2027-03-16T09:00', 'Le véhicule est déjà réservé à cette date : choisissez une date plus proche ou contactez l\'agence.'],
    'non proposée' => ['2027-03-14T18:00', 'Choisissez une nouvelle date de retour.'],
]);

it('ne propose la prolongation que sur une location en cours du titulaire (RG-19)', function () {
    $other = CustomerAccount::factory()->create(['customer_id' => Customer::factory()->create(['origin_agency_id' => $this->sfax->id])->id, 'email_verified_at' => now()]);
    $unlinked = CustomerAccount::factory()->create(['email_verified_at' => now()]);

    foreach ([$other, $unlinked] as $account) {
        $this->actingAs($account, 'customer')->get(route('client.rentals.extension', ['rental' => $this->contract->ulid]))->assertNotFound();
        $this->actingAs($account, 'customer')->post(route('client.rentals.extension.store', ['rental' => $this->contract->ulid]), ['retour' => '2027-03-14T09:00'])->assertNotFound();
    }

    $this->actingAs($this->account, 'customer')->get(route('client.rentals.extension', ['rental' => (string) $this->contract->id]))->assertNotFound();
    expect(CustomerRequest::query()->withoutGlobalScopes()->count())->toBe(0);
});

it('ne propose plus de prolongation une fois le retour prévu dépassé', function () {
    CarbonImmutable::setTestNow('2027-03-13 10:00');
    $this->actingAs($this->account, 'customer');

    expect(app(ExtensionRequests::class)->form($this->contract->ulid)?->choices)->toBe([]);

    $this->get(route('client.rentals'))->assertOk()
        ->assertSee('Retour prévu dépassé')
        ->assertDontSee('Demander une prolongation');
    $this->get(route('client.rentals.extension', ['rental' => $this->contract->ulid]))->assertOk()
        ->assertSee('ne se prolonge plus en ligne')
        ->assertDontSee('Envoyer la demande');

    expect(fn () => extRequest('2027-03-14T09:00'))->toThrow(ValidationException::class, 'Retour prévu dépassé');
    expect(CustomerRequest::query()->withoutGlobalScopes()->count())->toBe(0);
});

// --- Décision de l'agence ------------------------------------------------------------

it('accepte par la prolongation du comptoir : prix recalculé par le domaine, client prévenu', function () {
    $request = extRequest('2027-03-15T09:00');

    $extension = app(ReviewCustomerRequest::class)->acceptExtension($request, $this->agent);
    $contract = $this->contract->fresh();

    expect($extension->added_days)->toBe(2)
        ->and((string) $extension->total_amount)->toBe('200.000')
        ->and($contract?->ends_at->equalTo(CarbonImmutable::parse('2027-03-15 09:00')))->toBeTrue()
        ->and((string) $contract?->total_amount)->toBe('500.000')
        ->and($request->fresh())->status->toBe(CustomerRequestStatus::Accepted)->handled_by->toBe($this->agent->id);

    Notification::assertSentTo($this->account, ReservationUpdateNotification::class,
        fn ($n) => $n->event === ReservationUpdateNotification::EXTENSION_ACCEPTED);

    // Plus de demande ouverte : le client peut en envoyer une autre.
    $this->actingAs($this->account, 'customer')->get(route('client.rentals'))->assertSee('Demander une prolongation');
});

it('garde la demande ouverte si le véhicule a été réservé entre-temps', function () {
    $request = extRequest('2027-03-14T09:00');
    extCompetingReservation('2027-03-14 08:00', '2027-03-14 12:00');

    expect(fn () => app(ReviewCustomerRequest::class)->acceptExtension($request, $this->agent))->toThrow(VehicleUnavailable::class);
    expect($request->fresh()?->status)->toBe(CustomerRequestStatus::Open)
        ->and($this->contract->fresh()?->ends_at->equalTo(CarbonImmutable::parse('2027-03-13 09:00')))->toBeTrue();
    Notification::assertNotSentTo($this->account, ReservationUpdateNotification::class, fn ($n) => $n->event === ReservationUpdateNotification::EXTENSION_ACCEPTED);
});

it('refuse avec un motif gardé au back-office, le client lit un texte générique', function () {
    $request = extRequest();

    expect(fn () => app(ReviewCustomerRequest::class)->refuse($request, 'non', $this->agent))->toThrow(ValidationException::class);

    app(ReviewCustomerRequest::class)->refuse($request, 'Véhicule attendu en révision', $this->agent);

    expect($request->fresh())->status->toBe(CustomerRequestStatus::Refused)->refusal_reason->toBe('Véhicule attendu en révision');
    Notification::assertSentTo($this->account, ReservationUpdateNotification::class, function ($n) {
        $data = $n->toDatabase($this->account);

        return $n->event === ReservationUpdateNotification::EXTENSION_REFUSED && ! str_contains(json_encode($data, JSON_UNESCAPED_UNICODE), 'révision');
    });

    expect(fn () => app(ReviewCustomerRequest::class)->refuse($request->fresh(), 'Deuxième refus', $this->agent))->toThrow(ContractException::class);
});

it('réserve la décision aux utilisateurs de l\'agence du contrat', function () {
    $request = extRequest();

    expect(fn () => app(ReviewCustomerRequest::class)->acceptExtension($request, $this->agentSousse))->toThrow(ContractException::class)
        ->and(fn () => app(ReviewCustomerRequest::class)->refuse($request, 'Pas chez nous', $this->agentSousse))->toThrow(ContractException::class)
        ->and($request->fresh()?->status)->toBe(CustomerRequestStatus::Open);
});

it('accepte ou refuse depuis la fiche du contrat, et liste la demande dans « Aujourd\'hui »', function () {
    extRequest('2027-03-14T09:00');
    // La connexion client a fait de « customer » la garde par défaut : retour au back-office.
    $this->actingAs($this->agent, 'web');

    expect(app(TodayBoard::class)->extensionRequests())->toHaveCount(1)
        ->and(app(TodayBoard::class)->extensionRequests()[0]['meta'])->toContain('14/03/2027 09:00');

    Livewire::test(ViewContract::class, ['record' => $this->contract->getRouteKey()])
        ->assertActionVisible('acceptExtensionRequest')
        ->assertActionVisible('refuseExtensionRequest')
        ->callAction('acceptExtensionRequest')
        ->assertHasNoActionErrors()
        ->assertNotified('Prolongation acceptée jusqu\'au 14/03/2027 09:00 : 1 jour(s) ajouté(s), 100,000 DT HT. Client prévenu.');

    expect(app(TodayBoard::class)->extensionRequests())->toBe([]);

    Livewire::test(ViewContract::class, ['record' => $this->contract->getRouteKey()])
        ->assertActionHidden('acceptExtensionRequest');

    $this->actingAs($this->agentSousse, 'web');
    expect(app(TodayBoard::class)->extensionRequests())->toBe([]);
});
