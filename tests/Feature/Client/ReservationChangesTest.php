<?php

use App\Domain\Availability\Actions\CloseReservation;
use App\Domain\Availability\Exceptions\ReservationException;
use App\Domain\Availability\Period;
use App\Domain\CustomerPortal\Rentals\ChangeOutcome;
use App\Domain\CustomerPortal\Rentals\ReservationChanges;
use App\Domain\Pricing\QuoteCalculator;
use App\Domain\Rental\Actions\ReviewCustomerRequest;
use App\Enums\CustomerRequestStatus;
use App\Enums\CustomerRequestType;
use App\Enums\ReservationStatus;
use App\Filament\Pages\Today\TodayBoard;
use App\Filament\Resources\Reservations\Pages\ViewReservation;
use App\Models\Agency;
use App\Models\CustomerAccount;
use App\Models\CustomerRequest;
use App\Models\Reservation;
use App\Notifications\Client\ReservationUpdateNotification;
use App\Notifications\OnlineReservationChangedNotification;
use App\Notifications\ReservationChangeRequestNotification;
use App\Settings\OnlineSettings;
use App\Support\Authorization\Role;
use Carbon\CarbonImmutable;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;

/*
 * Phase 11, lot L9 : modification et annulation d'une réservation depuis l'espace client
 * (L-11, D116). Le 01/03/2027 ; réservation confirmée de Sousse du 12/03 10:00 au 15/03
 * 10:00, Citadine à 95 DT par jour (un seul véhicule) ; délai en ligne de 48 h, soit
 * jusqu'au 10/03/2027 10:00 compris. Aides : PublicCatalogueTest (catalogue*),
 * OnlineSearchTest (onlineOption), OnlineBookingTest (bookOnline, completeCustomerFor).
 */

uses(RefreshDatabase::class);

beforeEach(function () {
    Filament::setCurrentPanel(Filament::getPanel('admin'));
    Notification::fake();
    CarbonImmutable::setTestNow('2027-03-01 08:00');

    $settings = app(OnlineSettings::class);
    $settings->enabled = true;
    $settings->auto_confirm = true;
    $settings->change_deadline_hours = 48;
    $settings->save();

    $this->admin = withTwoFactor(userWithProfile(Role::Admin));
    $this->sousse = Agency::factory()->create(['code' => 'SOU', 'name' => 'Sousse', 'city' => 'Sousse']);
    $this->djerba = Agency::factory()->create(['code' => 'DJE', 'name' => 'Djerba', 'city' => 'Djerba']);
    $this->agent = userWithProfile(Role::AgencyUser, ['agency_id' => $this->sousse->id]);
    $this->agentDjerba = userWithProfile(Role::AgencyUser, ['agency_id' => $this->djerba->id]);

    $year = catalogueSeason($this->admin, 'Année 2027', '2027-01-01', '2027-12-31');
    $this->citadine = catalogueCategory('CIT', 'Citadine');
    catalogueGrid($this->admin, $this->citadine, $year, null, [[1, null, '95,000']]);
    catalogueVehicle($this->citadine, $this->sousse);
    $this->gps = onlineOption('GPS', 'GPS', 'per_day', '4.000');

    $this->account = CustomerAccount::factory()->create(['name' => 'Amel Ben Salah', 'email' => 'amel@example.tn', 'email_verified_at' => now()]);
    $this->customer = completeCustomerFor($this->account, $this->sousse);
    bookOnline($this->account);
    $this->reservation = Reservation::query()->withoutGlobalScopes()->sole();
    // Les services de l'espace client lisent le compte connecté (garde customer, RG-19).
    $this->actingAs($this->account, 'customer');
});

afterEach(fn () => CarbonImmutable::setTestNow());

function changeUrl(string $path): string
{
    return 'http://client.aviator.test'.$path;
}

function changePath(Reservation $reservation, string $action = 'modifier'): string
{
    return changeUrl('/compte/reservations/'.$reservation->ulid.'/'.$action);
}

function changeFresh(): Reservation
{
    return Reservation::query()->withoutGlobalScopes()->findOrFail(test()->reservation->id);
}

function changeRequest(): CustomerRequest
{
    return CustomerRequest::query()->withoutGlobalScopes()->where('reservation_id', test()->reservation->id)->latest('id')->firstOrFail();
}

it('propose la modification et l\'annulation sur la réservation à venir, au seul titulaire', function () {
    expect($this->reservation->status)->toBe(ReservationStatus::Confirmed);

    $this->actingAs($this->account, 'customer')->get(changeUrl('/compte/locations'))
        ->assertOk()
        ->assertSee('Modifiable et annulable en ligne jusqu\'au 10/03/2027 10:00', false)
        ->assertSee(changePath($this->reservation), false)
        ->assertSee(changePath($this->reservation, 'annuler'), false);

    $other = CustomerAccount::factory()->create(['email_verified_at' => now()]);
    completeCustomerFor($other, $this->sousse);
    $this->actingAs($other, 'customer');
    $this->get(changePath($this->reservation))->assertNotFound();
    $this->get(changePath($this->reservation, 'annuler'))->assertNotFound();
    $this->post(changePath($this->reservation, 'annuler'))->assertNotFound();
    $this->get(changeUrl('/compte/reservations/'.$this->reservation->number.'/modifier'))->assertNotFound();

    expect(changeFresh()->status)->toBe(ReservationStatus::Confirmed);
});

it('montre le nouveau prix calculé par le serveur, sans rien enregistrer', function () {
    $this->actingAs($this->account, 'customer')
        ->get(changePath($this->reservation).'?depart=2027-03-12T10:00&retour=2027-03-16T10:00&options[]=GPS')
        ->assertOk()
        ->assertSee('Nouveau prix')
        ->assertSee('396,000')
        ->assertSee('Enregistrer la modification');

    expect(changeFresh()->estimated_total_amount->toDecimalString())->toBe('285.000')
        ->and(changeFresh()->ends_at->format('Y-m-d H:i'))->toBe('2027-03-15 10:00');
});

it('modifie dans le délai : dates et options, prix recalculé par le comptoir, agence prévenue', function () {
    $this->actingAs($this->account, 'customer')
        ->post(changePath($this->reservation), ['depart' => '2027-03-12T10:00', 'retour' => '2027-03-16T10:00', 'options' => ['GPS']])
        ->assertRedirect(route('client.rentals'))
        ->assertSessionHas('status', 'Réservation modifiée. Le prix a été recalculé ; vous réglez à l\'agence, au départ.');

    $expected = app(QuoteCalculator::class)->quote($this->citadine->id, $this->sousse->id,
        new Period(CarbonImmutable::parse('2027-03-12 10:00'), CarbonImmutable::parse('2027-03-16 10:00')), [$this->gps->id => 1]);
    $reservation = changeFresh();

    expect($reservation->status)->toBe(ReservationStatus::Confirmed)
        ->and($reservation->ends_at->format('Y-m-d H:i'))->toBe('2027-03-16 10:00')
        ->and($reservation->estimated_total_amount->toDecimalString())->toBe($expected->totalExcludingTax->toDecimalString())
        ->and($reservation->estimated_total_amount->toDecimalString())->toBe('396.000')
        ->and($reservation->options()->pluck('quantity', 'option_id')->all())->toBe([$this->gps->id => 1])
        ->and(CustomerRequest::query()->withoutGlobalScopes()->count())->toBe(0);

    Notification::assertSentTo($this->account, ReservationUpdateNotification::class, fn (ReservationUpdateNotification $n): bool => $n->event === ReservationUpdateNotification::CHANGED);
    Notification::assertSentTo($this->agent, OnlineReservationChangedNotification::class);
    Notification::assertNotSentTo($this->agentDjerba, OnlineReservationChangedNotification::class);
});

it('respecte le délai à la minute : jusqu\'à l\'échéance directement, après par une demande', function () {
    $changes = app(ReservationChanges::class);
    $input = ['depart' => '2027-03-12T10:00', 'retour' => '2027-03-14T10:00'];

    CarbonImmutable::setTestNow('2027-03-10 10:00');
    expect($changes->change($this->account, $this->reservation->ulid, $input))->toBe(ChangeOutcome::Applied)
        ->and(changeFresh()->ends_at->format('Y-m-d H:i'))->toBe('2027-03-14 10:00');

    CarbonImmutable::setTestNow('2027-03-10 10:01');
    expect($changes->change($this->account, $this->reservation->ulid, ['depart' => '2027-03-12T10:00', 'retour' => '2027-03-13T10:00']))->toBe(ChangeOutcome::Requested)
        ->and(changeFresh()->ends_at->format('Y-m-d H:i'))->toBe('2027-03-14 10:00');

    $request = changeRequest();
    expect($request->type)->toBe(CustomerRequestType::Change)
        ->and($request->status)->toBe(CustomerRequestStatus::Open)
        ->and($request->agency_id)->toBe($this->sousse->id)
        ->and($request->payload['new_ends_at'])->toBe(CarbonImmutable::parse('2027-03-13 10:00')->toIso8601String())
        ->and($request->payload['indicative_total'])->toBe('95.000');

    Notification::assertSentTo($this->agent, ReservationChangeRequestNotification::class);
    Notification::assertSentTo($this->account, ReservationUpdateNotification::class, fn (ReservationUpdateNotification $n): bool => $n->event === ReservationUpdateNotification::CHANGE_REQUESTED);
});

it('refuse une modification sans véhicule libre ou hors des règles, sans rien changer', function () {
    catalogueVehicle($this->citadine, $this->sousse);
    $other = CustomerAccount::factory()->create(['email_verified_at' => now()]);
    completeCustomerFor($other, $this->sousse);
    bookOnline($other, from: '2027-03-15T12:00', to: '2027-03-18T10:00');
    bookOnline($other, from: '2027-03-16T12:00', to: '2027-03-18T10:00');

    $this->actingAs($this->account, 'customer');
    $this->from(changePath($this->reservation))
        ->post(changePath($this->reservation), ['depart' => '2027-03-12T10:00', 'retour' => '2027-03-17T10:00'])
        ->assertSessionHasErrors(['depart' => 'Plus de véhicule disponible dans cette catégorie à ces dates : choisissez d\'autres dates ou contactez l\'agence.']);
    $this->post(changePath($this->reservation), ['depart' => '2027-02-27T10:00', 'retour' => '2027-03-02T10:00'])->assertSessionHasErrors('depart');
    $this->post(changePath($this->reservation), ['depart' => '2027-03-12T10:00', 'retour' => '2027-03-11T10:00'])->assertSessionHasErrors(['retour' => 'Le retour doit être après le départ.']);

    expect(changeFresh()->ends_at->format('Y-m-d H:i'))->toBe('2027-03-15 10:00')
        ->and(changeFresh()->estimated_total_amount->toDecimalString())->toBe('285.000');
});

it('annule dans le délai : période libérée, motif fixe, agence prévenue', function () {
    $this->actingAs($this->account, 'customer')->get(changePath($this->reservation, 'annuler'))
        ->assertOk()->assertSee('La réservation est annulée tout de suite');

    $this->post(changePath($this->reservation, 'annuler'))
        ->assertRedirect(route('client.rentals'))
        ->assertSessionHas('status', 'Réservation annulée.');

    $reservation = changeFresh();
    expect($reservation->status)->toBe(ReservationStatus::Cancelled)
        ->and($reservation->cancellation_reason)->toBe(CloseReservation::ONLINE_REASON);

    // Capacité libérée : un autre client réserve la même période.
    $other = CustomerAccount::factory()->create(['email_verified_at' => now()]);
    completeCustomerFor($other, $this->sousse);
    bookOnline($other);
    expect(Reservation::query()->withoutGlobalScopes()->where('status', ReservationStatus::Confirmed->value)->count())->toBe(1);

    Notification::assertSentTo($this->account, ReservationUpdateNotification::class, fn (ReservationUpdateNotification $n): bool => $n->event === ReservationUpdateNotification::CANCELLED);
    Notification::assertSentTo($this->agent, OnlineReservationChangedNotification::class);
});

it('au-delà du délai, l\'annulation est une demande, une seule à la fois', function () {
    CarbonImmutable::setTestNow('2027-03-11 09:00');

    $this->actingAs($this->account, 'customer')->get(changeUrl('/compte/locations'))
        ->assertSee('Délai en ligne dépassé : votre demande sera transmise à l\'agence.', false);

    $this->post(changePath($this->reservation, 'annuler'))
        ->assertSessionHas('status', 'Demande d\'annulation envoyée à l\'agence : elle vous répond par notification.');

    expect(changeFresh()->status)->toBe(ReservationStatus::Confirmed)
        ->and(changeRequest()->type)->toBe(CustomerRequestType::Cancel);

    expect(fn () => app(ReservationChanges::class)->change($this->account, $this->reservation->ulid, ['depart' => '2027-03-12T10:00', 'retour' => '2027-03-14T10:00']))
        ->toThrow(ValidationException::class, 'Une demande est déjà en cours');

    $this->get(changeUrl('/compte/locations'))->assertSee('Annulation demandée · l\'agence vous répond par notification', false);
    expect(CustomerRequest::query()->withoutGlobalScopes()->count())->toBe(1);
});

it('une réservation remisée par l\'agence se modifie par une demande, s\'annule directement', function () {
    Reservation::query()->withoutGlobalScopes()->whereKey($this->reservation->id)->update(['discount_amount' => '20.000']);
    $changes = app(ReservationChanges::class);

    expect($changes->change($this->account, $this->reservation->ulid, ['depart' => '2027-03-12T10:00', 'retour' => '2027-03-14T10:00']))->toBe(ChangeOutcome::Requested)
        ->and(changeFresh()->discount_amount->toDecimalString())->toBe('20.000');

    app(ReviewCustomerRequest::class)->refuse(changeRequest(), 'Remise liée aux dates', $this->agent);

    expect($changes->cancel($this->account, $this->reservation->ulid))->toBe(ChangeOutcome::Applied)
        ->and(changeFresh()->status)->toBe(ReservationStatus::Cancelled);
});

it('l\'agence de départ accepte une modification demandée : prix recalculé, client prévenu', function () {
    CarbonImmutable::setTestNow('2027-03-11 09:00');
    app(ReservationChanges::class)->change($this->account, $this->reservation->ulid, ['depart' => '2027-03-12T10:00', 'retour' => '2027-03-16T10:00']);
    $review = app(ReviewCustomerRequest::class);

    expect(fn () => $review->acceptChange(changeRequest(), $this->agentDjerba))->toThrow(ReservationException::class)
        ->and(changeRequest()->status)->toBe(CustomerRequestStatus::Open);

    $review->acceptChange(changeRequest(), $this->agent);

    expect(changeFresh()->ends_at->format('Y-m-d H:i'))->toBe('2027-03-16 10:00')
        ->and(changeFresh()->estimated_total_amount->toDecimalString())->toBe('380.000')
        ->and(changeRequest()->status)->toBe(CustomerRequestStatus::Accepted)
        ->and(changeRequest()->handled_by)->toBe($this->agent->id);

    Notification::assertSentTo($this->account, ReservationUpdateNotification::class, fn (ReservationUpdateNotification $n): bool => $n->event === ReservationUpdateNotification::CHANGE_ACCEPTED);
});

it('l\'agence accepte une annulation demandée, ou refuse avec un motif gardé au back-office', function () {
    CarbonImmutable::setTestNow('2027-03-11 09:00');
    $changes = app(ReservationChanges::class);
    $review = app(ReviewCustomerRequest::class);

    $changes->cancel($this->account, $this->reservation->ulid);
    expect(fn () => $review->refuse(changeRequest(), 'Non', $this->agent))->toThrow(ValidationException::class);
    $review->refuse(changeRequest(), 'Véhicule déjà préparé pour le client', $this->agent);

    expect(changeFresh()->status)->toBe(ReservationStatus::Confirmed)
        ->and(changeRequest()->refusal_reason)->toBe('Véhicule déjà préparé pour le client');
    Notification::assertSentTo($this->account, ReservationUpdateNotification::class, fn (ReservationUpdateNotification $n): bool => $n->event === ReservationUpdateNotification::CHANGE_REFUSED);

    $changes->cancel($this->account, $this->reservation->ulid);
    $review->acceptCancel(changeRequest(), $this->agent);

    expect(changeFresh()->status)->toBe(ReservationStatus::Cancelled)
        ->and(changeFresh()->cancellation_reason)->toBe(ReviewCustomerRequest::CANCEL_REASON);
});

it('décide depuis la réservation, annoncée dans « Aujourd\'hui »', function () {
    CarbonImmutable::setTestNow('2027-03-11 09:00');
    app(ReservationChanges::class)->change($this->account, $this->reservation->ulid, ['depart' => '2027-03-12T10:00', 'retour' => '2027-03-16T10:00']);

    $this->actingAs($this->agent, 'web');
    expect((new TodayBoard($this->agent))->reservationChangeRequests())->toHaveCount(1);

    Livewire::test(ViewReservation::class, ['record' => $this->reservation->id])
        ->assertActionVisible('acceptChangeRequest')
        ->callAction('acceptChangeRequest')
        ->assertNotified('Demande acceptée, client prévenu.');

    expect(changeFresh()->ends_at->format('Y-m-d H:i'))->toBe('2027-03-16 10:00')
        ->and((new TodayBoard($this->agent))->reservationChangeRequests())->toBe([]);
});
