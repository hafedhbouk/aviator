<?php

use App\Domain\Notifications\DailyReservationsAlert;
use App\Domain\Notifications\DeviceName;
use App\Domain\Notifications\Exceptions\MandatoryNotificationException;
use App\Domain\Notifications\MyNotifications;
use App\Domain\Notifications\PushPreferences;
use App\Enums\NotificationType;
use App\Filament\Pages\ToolsPage;
use App\Livewire\MyNotificationsPanel;
use App\Models\Agency;
use App\Models\Customer;
use App\Models\NotificationPreference;
use App\Models\VehicleCategory;
use App\Settings\NotificationSettings;
use App\Support\Authorization\Role;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Notifications\DatabaseNotification;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Livewire\Livewire;

uses(RefreshDatabase::class);

/*
 * Phase 9, lot L11 (J-13, D87) : « Mes notifications » dans le profil et dans BO-Outils.
 * Interrupteurs limités à ce que l'utilisateur reçoit, « Demande d'approbation » non coupable
 * pour qui décide, appareils abonnés et leur retrait ; réglages A-09 des deux événements
 * ajoutés en L10.
 */

beforeEach(function () {
    Http::fake(['*' => Http::response('', 201)]);
    $this->sousse = Agency::factory()->create(['code' => 'SOU', 'name' => 'Sousse']);
    $this->superAdmin = withTwoFactor(userWithProfile(Role::SuperAdmin));
    $this->agent = userWithProfile(Role::AgencyUser, ['agency_id' => $this->sousse->id]);
});

/** @return list<string> */
function groupKeys(array $groups): array
{
    return array_column($groups, 'key');
}

it('ajoute aux réglages A-09 les deux nouveaux événements, actifs pour les utilisateurs d’agence', function (): void {
    $alerts = app(NotificationSettings::class)->alerts;

    expect($alerts['daily_reservations'])->toBe(['enabled' => true, 'days_before' => null, 'recipients' => ['agency_user']])
        ->and($alerts['recommendation_alert'])->toBe(['enabled' => true, 'days_before' => null, 'recipients' => ['agency_user']])
        ->and(array_keys(NotificationSettings::ALERTS))->toContain('daily_reservations', 'recommendation_alert');
});

it('n’affiche que les notifications que l’utilisateur peut recevoir', function (): void {
    $service = app(MyNotifications::class);

    expect(groupKeys($service->groups($this->agent)))->toBe(['late_returns', 'daily', 'recommendations', 'approval_decisions', 'online_reservations'])
        ->and(groupKeys($service->groups($this->superAdmin)))->toBe(['approvals', 'search_limit', 'online_reservations', 'incident_reminders', 'fines', 'transfer_damages']);

    // Échéances activées pour les utilisateurs d'agence dans A-09 : le groupe apparaît.
    $settings = app(NotificationSettings::class);
    $settings->alerts = array_replace($settings->alerts, ['insurance_expiry' => ['enabled' => true, 'days_before' => 15, 'recipients' => ['agency_user']]]);
    $settings->save();

    expect(groupKeys(app(MyNotifications::class)->groups($this->agent)))->toContain('due_dates');
});

it('coupe et rétablit le push d’un groupe, tous ses types, sans toucher au centre', function (): void {
    pushDevice($this->agent, 'https://fcm.googleapis.com/fcm/send/agent');

    Livewire::actingAs($this->agent)->test(MyNotificationsPanel::class)
        ->assertSee('Retards de restitution')
        ->call('toggle', 'late_returns');

    expect(NotificationPreference::query()->where('user_id', $this->agent->id)->where('type', 'late_return')->value('enabled'))->toBeFalse()
        ->and(app(PushPreferences::class)->allows($this->agent, NotificationType::LateReturn))->toBeFalse()
        ->and(collect(app(MyNotifications::class)->groups($this->agent))->firstWhere('key', 'late_returns')['enabled'])->toBeFalse();

    Livewire::actingAs($this->agent)->test(MyNotificationsPanel::class)->call('toggle', 'late_returns');

    expect(app(PushPreferences::class)->allows($this->agent, NotificationType::LateReturn))->toBeTrue();

    // Un groupe que l'utilisateur ne reçoit pas est ignoré.
    Livewire::actingAs($this->agent)->test(MyNotificationsPanel::class)->call('toggle', 'approvals');
    expect(NotificationPreference::query()->where('type', 'approval_request')->exists())->toBeFalse();
});

it('ne laisse pas couper les demandes d’approbation à qui les décide', function (): void {
    pushDevice($this->superAdmin, 'https://fcm.googleapis.com/fcm/send/sa');
    $approvals = collect(app(MyNotifications::class)->groups($this->superAdmin))->firstWhere('key', 'approvals');

    expect($approvals)->toMatchArray(['enabled' => true, 'locked' => true]);

    Livewire::actingAs($this->superAdmin)->test(MyNotificationsPanel::class)
        ->assertSeeHtml('aria-label="Demandes d&#039;approbation"')
        ->assertSee('Toujours active')
        ->call('toggle', 'approvals')
        ->assertNotified('Vous décidez les approbations : les demandes d\'approbation restent notifiées sur vos appareils.');

    expect(NotificationPreference::query()->where('user_id', $this->superAdmin->id)->exists())->toBeFalse()
        ->and(fn () => app(MyNotifications::class)->set($this->superAdmin, 'approvals', false))->toThrow(MandatoryNotificationException::class)
        ->and(app(PushPreferences::class)->allows($this->superAdmin, NotificationType::ApprovalRequest))->toBeTrue();
});

it('liste les appareils de l’utilisateur et n’en retire que les siens', function (): void {
    pushDevice($this->agent, 'https://fcm.googleapis.com/fcm/send/agent');
    pushDevice($this->superAdmin, 'https://fcm.googleapis.com/fcm/send/sa');
    $this->agent->pushSubscriptions()->update(['user_agent' => 'Mozilla/5.0 (Linux; Android 14; SM-A546B) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/131.0 Mobile Safari/537.36']);
    $own = (int) $this->agent->pushSubscriptions()->value('id');
    $other = (int) $this->superAdmin->pushSubscriptions()->value('id');

    Livewire::actingAs($this->agent)->test(MyNotificationsPanel::class)
        ->assertSee('Android · Chrome')
        ->call('removeDevice', $other)
        ->assertNotNotified()
        ->call('removeDevice', $own)
        ->assertNotified('Appareil retiré : il ne reçoit plus de notification.')
        ->assertSee('Aucun appareil');

    expect($this->agent->pushSubscriptions()->count())->toBe(0)
        ->and($this->superAdmin->pushSubscriptions()->count())->toBe(1);
});

it('nomme les appareils d’après leur navigateur', function (?string $userAgent, string $name): void {
    expect(DeviceName::fromUserAgent($userAgent))->toBe($name);
})->with([
    'iPhone' => ['Mozilla/5.0 (iPhone; CPU iPhone OS 17_5 like Mac OS X) AppleWebKit/605.1.15 (KHTML, like Gecko) Version/17.5 Mobile/15E148 Safari/604.1', 'iPhone · Safari'],
    'Edge' => ['Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/131.0.0.0 Safari/537.36 Edg/131.0.0.0', 'Windows · Edge'],
    'Firefox' => ['Mozilla/5.0 (Macintosh; Intel Mac OS X 14.5; rv:133.0) Gecko/20100101 Firefox/133.0', 'Mac · Firefox'],
    'inconnu' => [null, 'Appareil non identifié'],
]);

it('affiche le bloc dans le profil et dans BO-Outils', function (): void {
    $this->actingAs($this->superAdmin)->get('/admin/profile')->assertOk()->assertSee('Mes notifications')->assertSee('iOS 16.4');
    $this->actingAs($this->superAdmin)->get(ToolsPage::getUrl())->assertOk()->assertSee('Mes notifications')->assertSee('Demandes d&#039;approbation', false);
    $this->actingAs($this->agent)->get('/admin/profile')->assertOk()->assertSee('Récapitulatif des réservations du jour');
});

it('envoie le récapitulatif du jour aux destinataires du réglage A-09', function (): void {
    CarbonImmutable::setTestNow('2027-03-10 06:59');
    $admin = userWithProfile(Role::Admin);
    $customer = Customer::factory()->create(['origin_agency_id' => $this->sousse->id]);
    DB::table('reservations')->insert([
        'number' => 'RES-2027-00001', 'agency_id' => $this->sousse->id, 'return_agency_id' => $this->sousse->id, 'customer_id' => $customer->id,
        'vehicle_category_id' => VehicleCategory::factory()->create()->id, 'starts_at' => '2027-03-10 09:00', 'ends_at' => '2027-03-12 09:00',
        'status' => 'confirmed', 'quote' => '{}', 'estimated_total_amount' => '320.000', 'created_at' => now(), 'updated_at' => now(),
    ]);
    $settings = app(NotificationSettings::class);
    $settings->alerts = array_replace($settings->alerts, ['daily_reservations' => ['enabled' => true, 'days_before' => null, 'recipients' => ['admin']]]);
    $settings->save();

    expect(app(DailyReservationsAlert::class)->run(CarbonImmutable::parse('2027-03-10 07:00')))->toBe(1)
        ->and(DatabaseNotification::query()->where('notifiable_id', $admin->id)->count())->toBe(1)
        ->and(DatabaseNotification::query()->where('notifiable_id', $this->agent->id)->count())->toBe(0);

    CarbonImmutable::setTestNow();
});
