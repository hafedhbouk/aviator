<?php

use App\Domain\CustomerPortal\Notifications\CustomerPushPreferences;
use App\Domain\Notifications\CustomerRentalNotices;
use App\Enums\ContractStatus;
use App\Enums\CustomerAccountStatus;
use App\Enums\CustomerNotificationType;
use App\Enums\ReservationStatus;
use App\Models\Agency;
use App\Models\Customer;
use App\Models\CustomerAccount;
use App\Models\CustomerReminder;
use App\Models\PushSubscription;
use App\Models\VehicleCategory;
use App\Notifications\Client\CustomerMessageNotification;
use App\Notifications\Client\RentalNoticeNotification;
use App\Notifications\Client\ReservationUpdateNotification;
use App\Settings\OnlineSettings;
use App\Support\Authorization\Role;
use Carbon\CarbonImmutable;
use Illuminate\Console\Scheduling\Event;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Notifications\DatabaseNotification;
use Illuminate\Support\Facades\Http;
use Minishlink\WebPush\VAPID;

/*
 * Phase 11, lot L15 : notifications au client (L-20, D120). Le 10/03/2027 ; Amel Trabelsi
 * (Sousse) a un compte en ligne et un téléphone abonné. Services de push simulés
 * (Http::fake), contenu chiffré. Aides : MyRentalsTest (rentalContract, rentalReservation :
 * test()->category, test()->sousse).
 */

uses(RefreshDatabase::class);

const CLIENT_PHONE = 'https://fcm.googleapis.com/fcm/send/telephone-client';

beforeEach(function () {
    CarbonImmutable::setTestNow('2027-03-10 09:00');
    Http::fake(['*' => Http::response('', 201)]);
    $keys = VAPID::createVapidKeys();
    config([
        'aviator.push.enabled' => true,
        'webpush.vapid.public_key' => $keys['publicKey'], 'webpush.vapid.private_key' => $keys['privateKey'], 'webpush.vapid.subject' => 'https://aviator.test',
    ]);

    $settings = app(OnlineSettings::class);
    $settings->enabled = true;
    $settings->reminder_hour = 18;
    $settings->save();

    $this->sousse = Agency::factory()->create(['code' => 'SOU', 'name' => 'Sousse', 'city' => 'Sousse']);
    $this->category = VehicleCategory::factory()->create(['code' => 'CIT', 'name' => 'Citadine']);
    $this->agent = userWithProfile(Role::AgencyUser, ['agency_id' => $this->sousse->id]);
    $this->customer = Customer::factory()->create(['origin_agency_id' => $this->sousse->id, 'first_name' => 'Amel', 'last_name' => 'Trabelsi']);
    $this->account = CustomerAccount::factory()->create(['name' => 'Amel Trabelsi', 'customer_id' => $this->customer->id, 'email_verified_at' => now()]);
    $this->other = CustomerAccount::factory()->create(['email_verified_at' => now()]);
});

afterEach(fn () => CarbonImmutable::setTestNow());

function notifUrl(string $path): string
{
    return 'http://client.aviator.test'.$path;
}

function clientDevice(CustomerAccount $account, string $endpoint = CLIENT_PHONE): void
{
    $keys = browserKeys();
    $account->updatePushSubscription($endpoint, $keys['p256dh'], $keys['auth'], 'aes128gcm');
}

function clientPushes(string $endpoint = CLIENT_PHONE): int
{
    return count(Http::recorded(fn (Request $request): bool => $request->url() === $endpoint));
}

it('envoie la confirmation au centre et en push sur le téléphone du client, chiffrée et générique', function () {
    clientDevice($this->account);

    $this->account->notify(new ReservationUpdateNotification(ReservationUpdateNotification::CONFIRMED, 'RES-2027-00042'));

    $stored = DatabaseNotification::query()->where('notifiable_id', $this->account->id)->where('notifiable_type', CustomerAccount::class)->sole();
    expect($stored->data['title'])->toBe('Réservation confirmée')
        ->and($stored->data['reservation'])->toBe('RES-2027-00042')
        ->and($stored->data['url'])->toBe('/compte/locations')
        ->and(clientPushes())->toBe(1);
    Http::assertSent(fn (Request $request): bool => $request->hasHeader('Content-Encoding', 'aes128gcm')
        && ! str_contains($request->body(), 'Réservation confirmée') && ! str_contains($request->body(), 'RES-2027'));

    $push = (new ReservationUpdateNotification(ReservationUpdateNotification::CONFIRMED, 'RES-2027-00042'))->toWebPush($this->account, new ReservationUpdateNotification('confirmed', 'x'))->toArray();
    expect($push['title'])->toBe('Réservation confirmée')
        ->and($push['data']['url'])->toBe('/compte/locations')
        ->and(json_encode($push))->not->toContain('RES-2027')->not->toContain('client.aviator.test');
});

it('respecte le choix du client pour les cinq événements ; les réponses de l\'agence suivent toujours', function () {
    clientDevice($this->account);
    $preferences = app(CustomerPushPreferences::class);
    $preferences->set($this->account, CustomerNotificationType::ReservationConfirmed, false);
    $preferences->set($this->account, CustomerNotificationType::InvoiceAvailable, false);

    $this->account->refresh()->notify(new ReservationUpdateNotification(ReservationUpdateNotification::CONFIRMED, 'RES-2027-00042'));
    $this->account->notify(new RentalNoticeNotification(RentalNoticeNotification::INVOICE_AVAILABLE, 'FAC-1'));
    expect(clientPushes())->toBe(0)
        ->and($this->account->notifications()->count())->toBe(2);

    $this->account->notify(new CustomerMessageNotification(CustomerMessageNotification::ANSWERED));
    $this->account->notify(new RentalNoticeNotification(RentalNoticeNotification::DEPOSIT_REFUNDED, 'CTR-1'));
    expect(clientPushes())->toBe(2)
        ->and($preferences->all($this->account))->toBe([
            'reservation_confirmed' => false, 'departure_reminder' => true, 'return_reminder' => true, 'invoice_available' => false, 'deposit_refunded' => true,
        ]);
});

it('n\'envoie aucun push sans appareil, push coupé ou compte fermé', function () {
    $this->account->notify(new RentalNoticeNotification(RentalNoticeNotification::INVOICE_AVAILABLE, 'FAC-1'));
    expect(clientPushes())->toBe(0);

    clientDevice($this->account);
    config(['aviator.push.enabled' => false]);
    $this->account->notify(new RentalNoticeNotification(RentalNoticeNotification::INVOICE_AVAILABLE, 'FAC-2'));
    expect(clientPushes())->toBe(0);

    config(['aviator.push.enabled' => true]);
    $this->account->forceFill(['status' => CustomerAccountStatus::Closed])->save();
    $this->account->notify(new RentalNoticeNotification(RentalNoticeNotification::INVOICE_AVAILABLE, 'FAC-3'));
    expect(clientPushes())->toBe(0)->and($this->account->notifications()->count())->toBe(3);
});

it('montre les cinq interrupteurs dans « Compte » et enregistre un choix', function () {
    $this->actingAs($this->account, 'customer');

    $this->get(notifUrl('/compte'))->assertOk()
        ->assertSeeInOrder(['Confirmation de réservation', 'Rappel la veille du départ', 'Rappel de retour', 'Facture disponible', 'Restitution de caution', 'Offres et messages commerciaux'])
        ->assertSee('Ce téléphone')
        ->assertSee('Toutes mes notifications');

    $this->put(notifUrl('/compte/notifications/preferences'), ['type' => 'return_reminder', 'active' => '0'])
        ->assertRedirect(route('client.account').'#preferences');
    expect(app(CustomerPushPreferences::class)->enabled($this->account->refresh(), CustomerNotificationType::ReturnReminder))->toBeFalse();

    $this->put(notifUrl('/compte/notifications/preferences'), ['type' => 'inconnu', 'active' => '0'])->assertSessionHasErrors('type');
});

it('abonne le téléphone au seul compte connecté ; un appareil n\'a qu\'un destinataire', function () {
    $keys = browserKeys();
    $this->agent->updatePushSubscription(CLIENT_PHONE, $keys['p256dh'], $keys['auth'], 'aes128gcm');

    $this->actingAs($this->account, 'customer');
    $this->postJson(notifUrl('/compte/notifications/appareil'), ['endpoint' => CLIENT_PHONE, 'keys' => browserKeys(), 'contentEncoding' => 'aes128gcm'])
        ->assertCreated();

    $subscription = PushSubscription::query()->sole();
    expect($subscription->subscribable_type)->toBe(CustomerAccount::class)
        ->and($subscription->subscribable_id)->toBe($this->account->id)
        ->and($this->agent->pushSubscriptions()->count())->toBe(0);

    $this->postJson(notifUrl('/compte/notifications/appareil'), ['endpoint' => 'https://127.0.0.1/collecte', 'keys' => browserKeys()])->assertUnprocessable();

    // Un autre compte ne retire pas l'appareil d'Amel.
    $this->actingAs($this->other, 'customer');
    $this->deleteJson(notifUrl('/compte/notifications/appareil'), ['endpoint' => CLIENT_PHONE])->assertOk();
    expect($this->account->pushSubscriptions()->count())->toBe(1);

    $this->actingAs($this->account, 'customer');
    $this->deleteJson(notifUrl('/compte/notifications/appareil'), ['endpoint' => CLIENT_PHONE])->assertOk();
    expect(PushSubscription::query()->count())->toBe(0);
});

it('rappelle la veille du départ et du retour, une seule fois, à partir de l\'heure réglée', function () {
    clientDevice($this->account);
    $confirmed = rentalReservation($this->customer, ReservationStatus::Confirmed, '2027-03-11 10:00', '2027-03-14 10:00');
    rentalReservation($this->customer, ReservationStatus::Pending, '2027-03-11 15:00', '2027-03-13 10:00');
    rentalReservation($this->customer, ReservationStatus::Confirmed, '2027-03-12 10:00', '2027-03-14 10:00');
    $active = rentalContract($this->customer, $this->sousse, ContractStatus::Active, '2027-03-08 09:00', '2027-03-11 18:00');
    $notices = app(CustomerRentalNotices::class);

    expect($notices->remindTomorrow(CarbonImmutable::parse('2027-03-10 17:59')))->toBe(0);
    expect($notices->remindTomorrow(CarbonImmutable::parse('2027-03-10 18:00')))->toBe(2)
        ->and($notices->remindTomorrow(CarbonImmutable::parse('2027-03-10 19:00')))->toBe(0)
        ->and(CustomerReminder::query()->count())->toBe(2)
        ->and(clientPushes())->toBe(2);

    $events = $this->account->notifications()->get()->map(fn (DatabaseNotification $n): string => $n->data['event'].' '.$n->data['document'])->sort()->values()->all();
    expect($events)->toBe(['departure_reminder '.$confirmed->number, 'return_reminder '.$active->number]);

    $event = collect(app(Schedule::class)->events())->first(fn (Event $event): bool => $event->description === 'customer-reminders');
    expect($event?->expression)->toBe('0 * * * *');
});

it('n\'envoie aucun rappel tant que l\'espace client est fermé', function () {
    rentalReservation($this->customer, ReservationStatus::Confirmed, '2027-03-11 10:00', '2027-03-14 10:00');
    $settings = app(OnlineSettings::class);
    $settings->enabled = false;
    $settings->save();

    expect(app(CustomerRentalNotices::class)->remindTomorrow(CarbonImmutable::parse('2027-03-10 20:00')))->toBe(0);
});

it('garde tout dans le centre de notifications du seul titulaire, marqué lu après affichage', function () {
    $this->account->notify(new RentalNoticeNotification(RentalNoticeNotification::INVOICE_AVAILABLE, 'FAC-2027-00001'));
    $this->account->notify(new CustomerMessageNotification(CustomerMessageNotification::ANSWERED));
    $this->other->notify(new RentalNoticeNotification(RentalNoticeNotification::DEPOSIT_REFUNDED, 'CTR-9'));

    $this->actingAs($this->account, 'customer');
    $this->get(notifUrl('/compte'))->assertSeeText('2 non lues');

    $this->get(notifUrl('/compte/notifications'))->assertOk()
        ->assertSee('Facture disponible')
        ->assertSee('Réponse de l\'agence')
        ->assertSee('Nouvelle')
        ->assertSee('href="/compte/factures"', false)
        ->assertDontSee('Caution restituée');

    expect($this->account->unreadNotifications()->count())->toBe(0)
        ->and($this->other->unreadNotifications()->count())->toBe(1);
    $this->get(notifUrl('/compte/notifications'))->assertDontSee('Nouvelle');
});

it('sert un service worker sans cache et un manifeste propres à l\'espace client', function () {
    $this->get(notifUrl('/sw.js'))->assertOk()
        ->assertHeader('Content-Type', 'text/javascript; charset=utf-8')
        ->assertSee('showNotification', false)
        ->assertDontSee('caches.open', false);

    $this->get(notifUrl('/manifest.webmanifest'))->assertOk()->assertJsonPath('scope', '/')->assertJsonPath('name', 'Aviator Rent Car');

    $this->actingAs($this->account, 'customer');
    $this->get(notifUrl('/compte'))->assertSee('name="aviator-sw" content="/sw.js"', false);
});
