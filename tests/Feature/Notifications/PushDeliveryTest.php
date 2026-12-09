<?php

use App\Domain\Crm\Actions\AddRecommendation;
use App\Domain\Notifications\DailyReservationsAlert;
use App\Enums\NotificationType;
use App\Enums\RecommendationLevel;
use App\Enums\RecommendationStatus;
use App\Filament\Resources\Contracts\ContractResource;
use App\Models\Agency;
use App\Models\Customer;
use App\Models\CustomerRecommendation;
use App\Models\NotificationPreference;
use App\Models\VehicleCategory;
use App\Notifications\ApprovalRequestedNotification;
use App\Notifications\DailyReservationsNotification;
use App\Notifications\LateReturnNotification;
use App\Notifications\RecommendationAlertNotification;
use App\Support\Authorization\Role;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Notifications\DatabaseNotification;
use Illuminate\Notifications\SendQueuedNotifications;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;

uses(RefreshDatabase::class);

/*
 * Phase 9, lot L10 (J-12, J-14, D86 à D88) : chaque notification va au centre de
 * notifications, et en push vers chaque appareil abonné selon les préférences. Services de
 * push simulés (Http::fake) ; contenu vérifié chiffré.
 */

const PHONE = 'https://fcm.googleapis.com/fcm/send/telephone';
const LAPTOP = 'https://updates.push.services.mozilla.com/wpush/v2/portable';

beforeEach(function () {
    CarbonImmutable::setTestNow('2027-03-10 06:59');
    Http::fake(['*' => Http::response('', 201)]);

    $this->sousse = Agency::factory()->create(['code' => 'SOU', 'name' => 'Sousse']);
    $this->sfax = Agency::factory()->create(['code' => 'SFX', 'name' => 'Sfax']);
    $this->superAdmin = withTwoFactor(userWithProfile(Role::SuperAdmin));
    $this->agentSousse = userWithProfile(Role::AgencyUser, ['agency_id' => $this->sousse->id]);
    $this->agentSfax = userWithProfile(Role::AgencyUser, ['agency_id' => $this->sfax->id]);
    $this->category = VehicleCategory::factory()->create();
    $this->customer = Customer::factory()->create(['origin_agency_id' => $this->sousse->id, 'first_name' => 'Walid', 'last_name' => 'Saïdi']);

    $this->reservation = fn (Agency $agency, string $startsAt, string $status = 'confirmed'): int => DB::table('reservations')->insertGetId([
        'number' => 'RES-2027-'.str_pad((string) random_int(1, 99999), 5, '0', STR_PAD_LEFT), 'agency_id' => $agency->id, 'return_agency_id' => $agency->id, 'customer_id' => $this->customer->id,
        'vehicle_category_id' => $this->category->id, 'starts_at' => $startsAt, 'ends_at' => CarbonImmutable::parse($startsAt)->addDays(2),
        'status' => $status, 'quote' => '{}', 'estimated_total_amount' => '320.000', 'created_at' => now(), 'updated_at' => now(),
    ]);
});

afterEach(fn () => CarbonImmutable::setTestNow());

/** Envois simulés vers un service de push. */
function pushesTo(string $endpoint): int
{
    return count(Http::recorded(fn (Request $request): bool => $request->url() === $endpoint));
}

it('envoie une demande d’approbation au centre et en push sur chaque appareil, chiffrée', function (): void {
    pushDevice($this->superAdmin, PHONE);
    pushDevice($this->superAdmin, LAPTOP);

    $this->superAdmin->notify(new ApprovalRequestedNotification(42));

    expect(DatabaseNotification::query()->where('notifiable_id', $this->superAdmin->id)->sole()->data['title'])->toBe(ApprovalRequestedNotification::TITLE)
        ->and(pushesTo(PHONE))->toBe(1)
        ->and(pushesTo(LAPTOP))->toBe(1);
    Http::assertSent(fn (Request $request): bool => $request->hasHeader('Content-Encoding', 'aes128gcm')
        && ! str_contains($request->body(), ApprovalRequestedNotification::PUSH_BODY));
});

it('garde au centre seulement une alerte dont l’utilisateur a coupé le push, sauf l’approbation pour qui décide', function (): void {
    pushDevice($this->agentSousse, PHONE);
    pushDevice($this->superAdmin, LAPTOP);
    NotificationPreference::query()->create(['user_id' => $this->agentSousse->id, 'type' => NotificationType::LateReturn->value, 'enabled' => false]);
    NotificationPreference::query()->create(['user_id' => $this->superAdmin->id, 'type' => NotificationType::ApprovalRequest->value, 'enabled' => false]);

    $this->agentSousse->notify(new LateReturnNotification(7));
    $this->superAdmin->notify(new ApprovalRequestedNotification(42));

    expect(DatabaseNotification::query()->where('notifiable_id', $this->agentSousse->id)->count())->toBe(1)
        ->and(pushesTo(PHONE))->toBe(0)
        ->and(pushesTo(LAPTOP))->toBe(1);
});

it('n’envoie rien à un compte désactivé, et aucun push quand le push est coupé globalement', function (): void {
    pushDevice($this->agentSousse, PHONE);
    $this->agentSousse->forceFill(['is_active' => false])->save();
    $this->agentSousse->notify(new LateReturnNotification(7));

    expect(DatabaseNotification::query()->count())->toBe(0)->and(pushesTo(PHONE))->toBe(0);

    pushDevice($this->agentSfax, LAPTOP);
    config(['aviator.push.enabled' => false]);
    $this->agentSfax->notify(new LateReturnNotification(7));

    expect(DatabaseNotification::query()->where('notifiable_id', $this->agentSfax->id)->count())->toBe(1)
        ->and(pushesTo(LAPTOP))->toBe(0);
});

it('passe par la file `database`, et ne donne au push qu’un lien relatif vers la page', function (): void {
    Queue::fake();
    $this->agentSousse->notify(new LateReturnNotification(7));
    Queue::assertPushed(SendQueuedNotifications::class);

    $message = (new LateReturnNotification(7))->toWebPush($this->agentSousse, new LateReturnNotification(7))->toArray();
    expect($message['data']['url'])->toBe(parse_url(ContractResource::getUrl('view', ['record' => 7]), PHP_URL_PATH))->toStartWith('/admin/')
        ->and($message['tag'])->toBe('aviator-late_return')
        ->and($message['title'])->toBe(LateReturnNotification::PUSH_TITLE);
});

it('prévient chaque matin les agences de leurs départs et retours, une fois par jour', function (): void {
    pushDevice($this->agentSousse, PHONE);
    ($this->reservation)($this->sousse, '2027-03-10 09:00');
    ($this->reservation)($this->sousse, '2027-03-10 15:00');
    ($this->reservation)($this->sousse, '2027-03-11 09:00');                // demain
    ($this->reservation)($this->sousse, '2027-03-10 10:00', 'pending');     // pas encore confirmée

    $sent = app(DailyReservationsAlert::class)->run(CarbonImmutable::parse('2027-03-10 07:00'));

    $notification = DatabaseNotification::query()->where('notifiable_id', $this->agentSousse->id)->sole();
    expect($sent)->toBe(1)                                                   // Sfax : aucun mouvement
        ->and($notification->type)->toBe(DailyReservationsNotification::class)
        ->and($notification->data['body'])->toBe('Départs : 2 · retours : 0.')
        ->and(pushesTo(PHONE))->toBe(1)
        ->and(app(DailyReservationsAlert::class)->run(CarbonImmutable::parse('2027-03-10 07:30')))->toBe(0);
});

it('alerte l’agence d’une réservation à venir quand son client passe en vigilance, sans nom ni motif', function (): void {
    customerFoundBy($this->customer, $this->agentSfax);
    pushDevice($this->agentSousse, PHONE);
    $upcoming = ($this->reservation)($this->sousse, '2027-03-12 09:00');
    ($this->reservation)($this->sousse, '2027-03-01 09:00');                 // passée

    app(AddRecommendation::class)->handle($this->customer, ['level' => RecommendationLevel::Watch->value, 'reason_code' => 'serious_delay'], $this->agentSfax);

    $notification = DatabaseNotification::query()->where('notifiable_id', $this->agentSousse->id)->sole();
    $text = json_encode($notification->data, JSON_UNESCAPED_UNICODE);
    expect($notification->type)->toBe(RecommendationAlertNotification::class)
        ->and($notification->data['actions'][0]['url'])->toEndWith('/reservations/'.$upcoming)
        ->and($text)->not->toContain('Saïdi')->not->toContain('Walid')->not->toContain('vigilance')
        ->and(DatabaseNotification::query()->where('notifiable_id', $this->agentSfax->id)->count())->toBe(0)  // l'auteur
        ->and(pushesTo(PHONE))->toBe(1);

    // Un niveau « standard » ne déclenche rien.
    CustomerRecommendation::query()->create([
        'customer_id' => $this->customer->id, 'author_id' => $this->superAdmin->id, 'agency_id' => $this->sousse->id,
        'level' => RecommendationLevel::Standard, 'reason_code' => 'serious_delay', 'status' => RecommendationStatus::Effective,
    ]);
    expect(DatabaseNotification::query()->where('notifiable_id', $this->agentSousse->id)->count())->toBe(1);
});
