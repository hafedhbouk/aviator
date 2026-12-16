<?php

use App\Domain\Availability\Actions\CloseReservation;
use App\Domain\Availability\Actions\ReviewOnlineReservation;
use App\Domain\Availability\Actions\SaveReservation;
use App\Domain\Availability\Exceptions\ReservationException;
use App\Domain\Crm\Exceptions\CustomerBlocked;
use App\Domain\CustomerPortal\Booking\BookingOutcome;
use App\Domain\CustomerPortal\Booking\Exceptions\CategoryUnavailable;
use App\Domain\CustomerPortal\Booking\OnlineBooking;
use App\Domain\CustomerPortal\Booking\PlaceOnlineReservation;
use App\Domain\Notifications\MyNotifications;
use App\Enums\CustomerAccountStatus;
use App\Enums\RecommendationLevel;
use App\Enums\RecommendationStatus;
use App\Enums\ReservationStatus;
use App\Filament\Pages\Today\TodayBoard;
use App\Filament\Resources\Reservations\Pages\ViewReservation;
use App\Models\Agency;
use App\Models\Customer;
use App\Models\CustomerAccount;
use App\Models\CustomerRecommendation;
use App\Models\RatePlanLine;
use App\Models\Reservation;
use App\Models\User;
use App\Notifications\Client\ReservationUpdateNotification;
use App\Notifications\OnlineReservationNotification;
use App\Settings\OnlineSettings;
use App\Support\Authorization\Role;
use App\Support\Money\Money;
use Carbon\CarbonImmutable;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Livewire\Livewire;
use Spatie\Activitylog\Models\Activity;

/*
 * Phase 11, lot L8 : réservation en ligne (L-09, L-12, RG-21, D113 à D115, D125).
 * Scénario 20 (client en vigilance ou sur liste noire) ; expiration ; compte téléphone resté
 * en attente ; traitement par l'agence. Scénario 17 (concurrence) :
 * tests/Feature/Concurrency/OnlineReservationConcurrencyTest.php.
 * Aides partagées : PublicCatalogueTest (catalogue*) et OnlineSearchTest (searchUrl…).
 */

uses(RefreshDatabase::class);

beforeEach(function () {
    Filament::setCurrentPanel(Filament::getPanel('admin'));
    Notification::fake();
    CarbonImmutable::setTestNow('2027-03-01 08:00');

    $settings = app(OnlineSettings::class);
    $settings->enabled = true;
    $settings->save();

    $this->admin = withTwoFactor(userWithProfile(Role::Admin));
    $this->sousse = Agency::factory()->create(['code' => 'SOU', 'name' => 'Sousse', 'city' => 'Sousse', 'phone' => '73 000 000']);
    $this->djerba = Agency::factory()->create(['code' => 'DJE', 'name' => 'Djerba', 'city' => 'Djerba']);
    $this->agent = userWithProfile(Role::AgencyUser, ['agency_id' => $this->sousse->id]);
    $this->otherAgent = userWithProfile(Role::AgencyUser, ['agency_id' => $this->djerba->id]);

    $this->year = catalogueSeason($this->admin, 'Année 2027', '2027-01-01', '2027-12-31');
    $this->citadine = catalogueCategory('CIT', 'Citadine', ['deposit_amount' => Money::of('800.000')]);
    catalogueGrid($this->admin, $this->citadine, $this->year, null, [[1, null, '95,000']]);
    catalogueVehicle($this->citadine, $this->sousse);

    $this->account = CustomerAccount::factory()->create([
        'name' => 'Amel Ben Salah', 'email' => 'amel@example.tn', 'phone' => '+21650000000', 'email_verified_at' => now(),
    ]);
});

afterEach(fn () => CarbonImmutable::setTestNow());

/**
 * @param  list<string>  $options
 */
function bookOnline(CustomerAccount $account, array $options = [], string $category = 'CIT', string $from = '2027-03-12T10:00', string $to = '2027-03-15T10:00')
{
    $criteria = app(OnlineBooking::class)->criteria(['agence' => 'SOU', 'depart' => $from, 'retour' => $to]);

    return app(PlaceOnlineReservation::class)->handle($account, $criteria, $category, $options);
}

function completeCustomerFor(CustomerAccount $account, Agency $agency): Customer
{
    $customer = Customer::factory()->create(['origin_agency_id' => $agency->id, 'needs_completion' => false]);
    $account->forceFill(['customer_id' => $customer->id])->save();

    return $customer;
}

function onlineRecommend(Customer $customer, Agency $agency, RecommendationLevel $level, User $author): void
{
    CustomerRecommendation::query()->create([
        'customer_id' => $customer->id, 'agency_id' => $agency->id, 'level' => $level,
        'status' => RecommendationStatus::Effective, 'reason_code' => 'unpaid', 'author_id' => $author->id,
    ]);
}

function onlineReservation(): Reservation
{
    return Reservation::query()->withoutGlobalScopes()->where('channel', SaveReservation::CHANNEL_ONLINE)->sole();
}

// --- Réservation et fiche client (D114, D125) -------------------------------------

it('crée une fiche à compléter, rattachée au compte, et une réservation en attente au prix du devis', function () {
    $result = bookOnline($this->account);

    $reservation = onlineReservation();
    $customer = Customer::query()->withoutGlobalScopes()->findOrFail($reservation->customer_id);

    expect($result->outcome)->toBe(BookingOutcome::Pending)
        ->and($result->number)->toBe($reservation->number)
        ->and($reservation->status)->toBe(ReservationStatus::Pending)
        ->and($reservation->channel)->toBe('online')
        ->and($reservation->created_by)->toBeNull()
        ->and($reservation->vehicle_id)->toBeNull()
        ->and($reservation->expires_at?->equalTo(CarbonImmutable::now()->addHours(24)))->toBeTrue()
        ->and($reservation->estimated_total_amount->toDecimalString())->toBe('285.000')
        ->and($customer->needs_completion)->toBeTrue()
        ->and($customer->first_name)->toBe('Amel')
        ->and($customer->last_name)->toBe('Ben Salah')
        ->and($customer->email)->toBe('amel@example.tn')
        ->and($customer->origin_agency_id)->toBe($this->sousse->id)
        ->and($this->account->refresh()->customer_id)->toBe($customer->id)
        ->and(Activity::query()->where('event', 'online_customer_created')->count())->toBe(1);

    // Une seconde réservation réutilise la même fiche.
    catalogueVehicle($this->citadine, $this->sousse);
    bookOnline($this->account, from: '2027-04-12T10:00', to: '2027-04-15T10:00');
    expect(Customer::query()->withoutGlobalScopes()->count())->toBe(1);
});

it('prévient le client et les seuls utilisateurs de l\'agence de départ, sans donnée sensible', function () {
    bookOnline($this->account);
    $reservation = onlineReservation();

    Notification::assertSentTo($this->account, ReservationUpdateNotification::class,
        fn (ReservationUpdateNotification $notification): bool => $notification->event === ReservationUpdateNotification::RECEIVED);
    Notification::assertSentTo($this->agent, OnlineReservationNotification::class,
        fn (OnlineReservationNotification $notification): bool => $notification->reservationId === $reservation->id);
    Notification::assertNotSentTo($this->otherAgent, OnlineReservationNotification::class);

    foreach (ReservationUpdateNotification::TEXTS as [$title, $body]) {
        expect($title.$body)->not->toContain('DT')->not->toContain('2027');
    }
    expect(OnlineReservationNotification::PUSH_BODY)->not->toContain('Amel');
});

it('confirme tout de suite si le réglage le permet, l\'e-mail est vérifié et la fiche complète', function () {
    $settings = app(OnlineSettings::class);
    $settings->auto_confirm = true;
    $settings->save();
    completeCustomerFor($this->account, $this->sousse);

    $result = bookOnline($this->account);

    expect($result->outcome)->toBe(BookingOutcome::Confirmed)
        ->and(onlineReservation()->status)->toBe(ReservationStatus::Confirmed)
        ->and(onlineReservation()->expires_at)->toBeNull();
    Notification::assertSentTo($this->account, ReservationUpdateNotification::class,
        fn (ReservationUpdateNotification $notification): bool => $notification->event === ReservationUpdateNotification::CONFIRMED);
    Notification::assertNothingSentTo($this->agent);
});

it('laisse en attente, même en confirmation immédiate, un compte téléphone (D113) ou une fiche à compléter (D125)', function () {
    $settings = app(OnlineSettings::class);
    $settings->auto_confirm = true;
    $settings->save();

    $phone = CustomerAccount::factory()->create(['name' => 'Sami Gharbi', 'email' => null, 'phone' => '+21622000000', 'email_verified_at' => null]);
    completeCustomerFor($phone, $this->sousse);
    expect(bookOnline($phone)->outcome)->toBe(BookingOutcome::Pending);

    catalogueVehicle($this->citadine, $this->sousse);
    expect(bookOnline($this->account)->outcome)->toBe(BookingOutcome::Pending);
});

it('fait expirer la demande au plus tard au départ', function () {
    $result = bookOnline($this->account, from: '2027-03-01T14:00', to: '2027-03-03T14:00');

    expect($result->expiresAt?->equalTo(CarbonImmutable::parse('2027-03-01 14:00')))->toBeTrue();
});

it('retient la capacité dès l\'attente : la catégorie disparaît de la recherche', function () {
    bookOnline($this->account);

    $this->get(searchUrl('/vehicules'))->assertOk()->assertSee('Aucun véhicule disponible à ces dates à Sousse');
    expect(fn () => bookOnline(CustomerAccount::factory()->create(['email_verified_at' => now()])))
        ->toThrow(CategoryUnavailable::class);
});

// --- Scénario 20 : vigilance et liste noire (L-12, D115) ---------------------------

it('oriente vers l\'agence un client sur liste noire ou en vigilance, sans réservation ni motif (scénario 20)', function (RecommendationLevel $level, string $cause) {
    $customer = completeCustomerFor($this->account, $this->sousse);
    onlineRecommend($customer, $this->sousse, $level, $this->admin);

    $result = bookOnline($this->account);

    expect($result->outcome)->toBe(BookingOutcome::ContactAgency)
        ->and($result->number)->toBeNull()
        ->and(Reservation::query()->withoutGlobalScopes()->count())->toBe(0);

    $log = Activity::query()->where('event', 'online_booking_refused')->sole();
    expect($log->subject_id)->toBe($customer->id)->and($log->properties['cause'])->toBe($cause);
    Notification::assertNothingSent();
})->with([
    'liste noire' => [RecommendationLevel::Blacklist, 'blacklist'],
    'vigilance' => [RecommendationLevel::Watch, 'watch'],
]);

it('affiche « Contactez l\'agence » sans mot qui trahisse la cause, avec le téléphone de l\'agence', function () {
    $customer = completeCustomerFor($this->account, $this->sousse);
    onlineRecommend($customer, $this->sousse, RecommendationLevel::Blacklist, $this->admin);

    $response = $this->actingAs($this->account, 'customer')
        ->post(searchUrl('/devis/reserver'), ['agence' => 'SOU', 'depart' => '2027-03-12T10:00', 'retour' => '2027-03-15T10:00', 'categorie' => 'CIT']);
    $response->assertRedirect(route('client.booking-result'));

    $page = $this->actingAs($this->account, 'customer')->get(route('client.booking-result'))->assertOk()
        ->assertSee('Contactez l\'agence pour finaliser')
        ->assertSee('tel:73000000', false)
        ->getContent();

    foreach (['liste noire', 'vigilance', 'risque', 'refus', 'bloqu'] as $word) {
        expect(mb_strtolower($page))->not->toContain($word);
    }
});

// --- Parcours dans l'espace client -------------------------------------------------

it('réserve depuis le devis et affiche la demande envoyée, une seule fois', function () {
    $this->actingAs($this->account, 'customer')->get(searchUrl('/devis', ['categorie' => 'CIT']))->assertOk()
        ->assertSee('Réservation au nom de Amel Ben Salah')
        ->assertSee(route('client.booking.store'), false);

    $this->actingAs($this->account, 'customer')
        ->post(searchUrl('/devis/reserver'), ['agence' => 'SOU', 'depart' => '2027-03-12T10:00', 'retour' => '2027-03-15T10:00', 'categorie' => 'CIT'])
        ->assertRedirect(route('client.booking-result'));

    $this->actingAs($this->account, 'customer')->get(route('client.booking-result'))->assertOk()
        ->assertSee('Demande envoyée à l&#039;agence', false)
        ->assertSee(onlineReservation()->number)
        ->assertSee('285,000 DT')
        ->assertSee('800,000 DT');

    // Résultat lu une seule fois : un rechargement revient à l'accueil.
    $this->actingAs($this->account, 'customer')->get(route('client.booking-result'))->assertRedirect(route('client.home'));
});

it('renvoie aux résultats quand la dernière place vient d\'être prise (scénario 17, sans concurrence)', function () {
    holdWithoutVehicle($this->citadine, $this->sousse, '2027-03-10 09:00', '2027-03-20 09:00');

    $this->actingAs($this->account, 'customer')
        ->post(searchUrl('/devis/reserver'), ['agence' => 'SOU', 'depart' => '2027-03-12T10:00', 'retour' => '2027-03-15T10:00', 'categorie' => 'CIT'])
        ->assertRedirect(searchUrl('/vehicules'))
        ->assertSessionHas('status', 'Cette catégorie n\'est plus disponible à ces dates.');
});

it('exige la connexion pour réserver', function () {
    $this->post(searchUrl('/devis/reserver'), ['agence' => 'SOU', 'categorie' => 'CIT'])->assertRedirect(route('client.login'));
    expect(Reservation::query()->withoutGlobalScopes()->count())->toBe(0);
});

// --- Expiration (RG-21) ------------------------------------------------------------

it('fait expirer une demande sans réponse, libère la capacité et prévient le client', function () {
    bookOnline($this->account);
    CarbonImmutable::setTestNow('2027-03-02 08:01');

    expect(app(CloseReservation::class)->expireDue())->toBe(1)
        ->and(onlineReservation()->status)->toBe(ReservationStatus::Expired);
    Notification::assertSentTo($this->account, ReservationUpdateNotification::class,
        fn (ReservationUpdateNotification $notification): bool => $notification->event === ReservationUpdateNotification::EXPIRED);

    $this->get(searchUrl('/vehicules'))->assertOk()->assertSee('Citadine');
});

it('n\'enregistre plus aucun avis dans un compte dont les données sont effacées (revue de branche, L20)', function () {
    bookOnline($this->account);
    $this->account->forceFill(['status' => CustomerAccountStatus::Closed, 'deletion_requested_at' => now(), 'data_erased_at' => now()])->save();
    $notification = new ReservationUpdateNotification(ReservationUpdateNotification::EXPIRED, onlineReservation()->number);

    expect($notification->via($this->account->refresh()))->toBe([]);

    // Par le vrai chemin : la demande expire, aucun canal ne reçoit l'avis.
    CarbonImmutable::setTestNow('2027-03-02 08:01');
    expect(app(CloseReservation::class)->expireDue())->toBe(1);
    Notification::assertNotSentTo($this->account, ReservationUpdateNotification::class,
        fn (ReservationUpdateNotification $sent): bool => $sent->event === ReservationUpdateNotification::EXPIRED);
});

// --- Traitement par l'agence -------------------------------------------------------

it('confirme une demande une fois la fiche complétée, au prix annoncé, et prévient le client', function () {
    bookOnline($this->account);
    $reservation = onlineReservation();

    expect(fn () => app(ReviewOnlineReservation::class)->confirm($reservation, $this->agent))->toThrow(CustomerBlocked::class);

    Customer::query()->withoutGlobalScopes()->whereKey($reservation->customer_id)->update(['needs_completion' => false]);
    // La grille change entre-temps : le prix annoncé est conservé.
    RatePlanLine::query()->update(['daily_amount' => '150.000']);

    $confirmed = app(ReviewOnlineReservation::class)->confirm($reservation, $this->agent);

    expect($confirmed->status)->toBe(ReservationStatus::Confirmed)
        ->and($confirmed->expires_at)->toBeNull()
        ->and($confirmed->estimated_total_amount->toDecimalString())->toBe('285.000');
    Notification::assertSentTo($this->account, ReservationUpdateNotification::class,
        fn (ReservationUpdateNotification $notification): bool => $notification->event === ReservationUpdateNotification::CONFIRMED);

    expect(fn () => app(ReviewOnlineReservation::class)->confirm($confirmed, $this->agent))->toThrow(ReservationException::class);
});

it('refuse une demande avec un motif gardé au back-office, et prévient le client par un texte générique', function () {
    bookOnline($this->account);
    $reservation = onlineReservation();

    expect(fn () => app(ReviewOnlineReservation::class)->refuse($reservation, 'non', $this->agent))
        ->toThrow(ReservationException::class);

    $refused = app(ReviewOnlineReservation::class)->refuse($reservation, 'Véhicule immobilisé pour panne', $this->agent);

    expect($refused->status)->toBe(ReservationStatus::Cancelled)
        ->and($refused->cancellation_reason)->toBe('Véhicule immobilisé pour panne');
    Notification::assertSentTo($this->account, ReservationUpdateNotification::class,
        fn (ReservationUpdateNotification $notification): bool => $notification->event === ReservationUpdateNotification::REFUSED
            && ! str_contains(json_encode($notification->toDatabase($this->account), JSON_UNESCAPED_UNICODE), 'panne'));
});

it('réserve le traitement aux utilisateurs de l\'agence de départ', function () {
    bookOnline($this->account);
    Customer::query()->withoutGlobalScopes()->update(['needs_completion' => false]);

    expect(fn () => app(ReviewOnlineReservation::class)->confirm(onlineReservation(), $this->otherAgent))
        ->toThrow(ReservationException::class)
        ->and(fn () => app(ReviewOnlineReservation::class)->refuse(onlineReservation(), 'Motif suffisant ici', $this->otherAgent))
        ->toThrow(ReservationException::class);
});

it('propose confirmer et refuser sur la réservation en ligne, à la place de l\'annulation', function () {
    bookOnline($this->account);
    $this->actingAs($this->agent);

    Livewire::test(ViewReservation::class, ['record' => onlineReservation()->getRouteKey()])
        ->assertActionVisible('confirmOnline')
        ->assertActionVisible('refuseOnline')
        ->assertActionHidden('cancel')
        ->callAction('refuseOnline', ['reason' => 'Plus de véhicule disponible'])
        ->assertHasNoActionErrors();

    expect(onlineReservation()->status)->toBe(ReservationStatus::Cancelled);
});

it('liste les demandes en ligne dans « Aujourd\'hui » de l\'agence', function () {
    bookOnline($this->account);
    $this->actingAs($this->agent);

    $requests = (new TodayBoard($this->agent))->onlineRequests();

    expect($requests)->toHaveCount(1)
        ->and($requests[0]['number'])->toBe(onlineReservation()->number)
        ->and($requests[0]['customer'])->toBe('Amel Ben Salah');

    $this->actingAs($this->otherAgent);
    expect((new TodayBoard($this->otherAgent))->onlineRequests())->toBe([]);
});

it('propose le réglage push des demandes en ligne à tout utilisateur', function () {
    $keys = array_column(app(MyNotifications::class)->groups($this->agent), 'key');

    expect($keys)->toContain('online_reservations');
});

it('inscrit le parrain sur la fiche créée à la première réservation d\'un compte parrainé (L-22, K-13)', function () {
    $parrain = Customer::factory()->create(['origin_agency_id' => $this->sousse->id]);
    $parrainAccount = CustomerAccount::factory()->create(['customer_id' => $parrain->id, 'email_verified_at' => now()]);
    $this->account->forceFill(['referred_by_account_id' => $parrainAccount->id])->save();

    bookOnline($this->account);

    $customer = Customer::query()->withoutGlobalScopes()->findOrFail($this->account->refresh()->customer_id);
    expect($customer->referrer_customer_id)->toBe($parrain->id);

    // Le client ne voit nulle part son parrain.
    $this->actingAs($this->account, 'customer')->get(route('client.account'))->assertOk()->assertDontSee($parrain->displayName());
});

it('montre à l\'agence toutes les demandes en attente, sans en cacher au-delà de cinq (revue de branche, L20)', function () {
    foreach (range(1, 7) as $day) {
        $start = CarbonImmutable::parse('2027-03-05 10:00')->addDays($day * 2);
        bookOnline($this->account, from: $start->format('Y-m-d\TH:i'), to: $start->addDay()->format('Y-m-d\TH:i'));
    }

    $this->actingAs($this->agent);

    expect((new TodayBoard($this->agent))->onlineRequests())->toHaveCount(7);
});
