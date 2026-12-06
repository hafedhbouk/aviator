<?php

use App\Domain\Notifications\PushEndpoints;
use App\Models\PushSubscription;
use App\Notifications\TestPushNotification;
use App\Support\Authorization\Role;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Minishlink\WebPush\VAPID;
use Spatie\Activitylog\Models\Activity;

uses(RefreshDatabase::class);

/*
 * Phase 9, lot L0 : abonnement d'un appareil et notification d'essai (J-12, J-13, D86, D87).
 * Aucun service de push réel : le client HTTP de Laravel est simulé, et le contenu envoyé
 * est vérifié chiffré (RFC 8291) et signé (VAPID).
 */

const FCM = 'https://fcm.googleapis.com/fcm/send/appareil-de-test';

/**
 * Clés d'un navigateur fictif : clé publique P-256 non compressée et secret d'authentification.
 *
 * @return array{p256dh: string, auth: string}
 */
function browserKeys(): array
{
    $key = openssl_pkey_new(['curve_name' => 'prime256v1', 'private_key_type' => OPENSSL_KEYTYPE_EC]);
    $details = openssl_pkey_get_details($key);
    $encode = fn (string $bytes): string => rtrim(strtr(base64_encode($bytes), '+/', '-_'), '=');

    return [
        'p256dh' => $encode("\x04".str_pad($details['ec']['x'], 32, "\0", STR_PAD_LEFT).str_pad($details['ec']['y'], 32, "\0", STR_PAD_LEFT)),
        'auth' => $encode(random_bytes(16)),
    ];
}

function subscribe(string $endpoint = FCM): array
{
    return ['endpoint' => $endpoint, 'keys' => browserKeys(), 'contentEncoding' => 'aes128gcm'];
}

beforeEach(function () {
    $keys = VAPID::createVapidKeys();
    config(['webpush.vapid.public_key' => $keys['publicKey'], 'webpush.vapid.private_key' => $keys['privateKey'], 'webpush.vapid.subject' => 'https://aviator.test']);

    $this->agent = userWithProfile(Role::AgencyUser);
    $this->superAdmin = withTwoFactor(userWithProfile(Role::SuperAdmin));
});

it('enregistre l\'appareil de l\'utilisateur connecté', function () {
    $this->actingAs($this->agent)
        ->withHeader('User-Agent', 'Mozilla/5.0 (Linux; Android 14) Chrome/131')
        ->postJson(route('filament.admin.push.subscribe'), subscribe())
        ->assertCreated();

    $subscription = PushSubscription::query()->sole();
    expect($subscription->subscribable_id)->toBe($this->agent->id)
        ->and($subscription->endpoint)->toBe(FCM)
        ->and($subscription->user_agent)->toContain('Android 14');

    // Même appareil réabonné : une seule ligne.
    $this->actingAs($this->agent)->postJson(route('filament.admin.push.subscribe'), subscribe())->assertCreated();
    expect(PushSubscription::query()->count())->toBe(1);
});

it('refuse un service de push inconnu et journalise le refus', function (string $endpoint) {
    $this->actingAs($this->agent)->postJson(route('filament.admin.push.subscribe'), subscribe($endpoint))->assertUnprocessable();

    expect(PushSubscription::query()->count())->toBe(0);
})->with([
    'adresse interne' => 'https://127.0.0.1/collecte',
    'http' => 'http://fcm.googleapis.com/fcm/send/x',
    'hôte imitant Google' => 'https://fcm.googleapis.com.exemple.net/x',
    'autre port' => 'https://fcm.googleapis.com:8443/x',
    'identifiants dans l\'adresse' => 'https://u:p@fcm.googleapis.com/x',
    'site quelconque' => 'https://exemple.net/x',
]);

it('journalise le refus d\'un service inconnu sans l\'adresse complète', function () {
    $this->actingAs($this->agent)->postJson(route('filament.admin.push.subscribe'), subscribe('https://exemple.net/secret'))->assertUnprocessable();

    $entry = Activity::query()->where('log_name', 'security')->where('event', 'push_endpoint_refused')->sole();
    expect($entry->causer_id)->toBe($this->agent->id)
        ->and($entry->properties->toArray())->toBe(['host' => 'exemple.net']);
});

it('accepte les services de push des navigateurs courants', function () {
    expect(PushEndpoints::isAllowed('https://fcm.googleapis.com/fcm/send/a'))->toBeTrue()
        ->and(PushEndpoints::isAllowed('https://web.push.apple.com/QK7'))->toBeTrue()
        ->and(PushEndpoints::isAllowed('https://updates.push.services.mozilla.com/wpush/v2/a'))->toBeTrue()
        ->and(PushEndpoints::isAllowed('https://wns2-par02p.notify.windows.com/w/?token=a'))->toBeTrue()
        ->and(PushEndpoints::isAllowed('https://push.apple.com/a'))->toBeFalse()
        ->and(PushEndpoints::isAllowed('https://evilpush.apple.com.exemple.net/a'))->toBeFalse();
});

it('exige une session, et la 2FA pour le super admin', function () {
    $this->postJson(route('filament.admin.push.subscribe'), subscribe())->assertUnauthorized();

    $withoutTwoFactor = userWithProfile(Role::SuperAdmin);
    $this->actingAs($withoutTwoFactor)->postJson(route('filament.admin.push.subscribe'), subscribe())->assertStatus(302);
    expect(PushSubscription::query()->count())->toBe(0);

    $this->actingAs($this->superAdmin)->postJson(route('filament.admin.push.subscribe'), subscribe())->assertCreated();
});

it('ne retire que les appareils de l\'utilisateur', function () {
    $this->actingAs($this->agent)->postJson(route('filament.admin.push.subscribe'), subscribe())->assertCreated();

    $this->actingAs($this->superAdmin)->deleteJson(route('filament.admin.push.unsubscribe'), ['endpoint' => FCM])->assertOk();
    expect(PushSubscription::query()->count())->toBe(1);

    $this->actingAs($this->agent)->deleteJson(route('filament.admin.push.unsubscribe'), ['endpoint' => FCM])->assertOk();
    expect(PushSubscription::query()->count())->toBe(0);
});

it('envoie la notification d\'essai chiffrée et signée, sans texte en clair', function () {
    Http::fake([FCM => Http::response('', 201)]);
    $this->actingAs($this->agent)->postJson(route('filament.admin.push.subscribe'), subscribe())->assertCreated();

    $this->actingAs($this->agent)->postJson(route('filament.admin.push.test'))
        ->assertOk()
        ->assertJson(['sent' => 1]);

    Http::assertSentCount(1);
    Http::assertSent(function (Request $request): bool {
        return $request->url() === FCM
            && $request->hasHeader('Content-Encoding', 'aes128gcm')
            && str_starts_with($request->header('Authorization')[0], 'vapid t=')
            && ! str_contains($request->body(), TestPushNotification::TITLE)
            && ! str_contains($request->body(), TestPushNotification::BODY);
    });
    expect(PushSubscription::query()->sole()->last_used_at)->not->toBeNull();
});

it('supprime un abonnement expiré signalé par le service de push', function () {
    Http::fake([FCM => Http::response('', 410)]);
    $this->actingAs($this->agent)->postJson(route('filament.admin.push.subscribe'), subscribe())->assertCreated();

    $this->actingAs($this->agent)->postJson(route('filament.admin.push.test'))->assertStatus(502);

    expect(PushSubscription::query()->count())->toBe(0);
});

it('refuse l\'essai sans appareil abonné ou quand le push est désactivé', function () {
    Http::fake();

    $this->actingAs($this->agent)->postJson(route('filament.admin.push.test'))->assertUnprocessable();

    $this->actingAs($this->agent)->postJson(route('filament.admin.push.subscribe'), subscribe())->assertCreated();
    config(['aviator.push.enabled' => false]);
    $this->actingAs($this->agent)->postJson(route('filament.admin.push.test'))->assertUnprocessable();

    Http::assertNothingSent();
});
