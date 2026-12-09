<?php

use App\Domain\Availability\Actions\SaveReservation;
use App\Domain\Setup\Actions\SaveRatePlan;
use App\Domain\Setup\Actions\SaveSeason;
use App\Enums\ApprovalStatus;
use App\Filament\Resources\ApprovalRequests\Pages\ViewApprovalRequest;
use App\Models\Agency;
use App\Models\ApprovalRequest;
use App\Models\Customer;
use App\Models\Vehicle;
use App\Models\VehicleCategory;
use App\Models\VehicleDocument;
use App\Notifications\ApprovalDecidedNotification;
use App\Notifications\ApprovalRequestedNotification;
use App\Notifications\AviatorNotification;
use App\Support\Authorization\Role;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Notifications\Events\NotificationSent;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Http;
use Livewire\Livewire;
use NotificationChannels\WebPush\WebPushChannel;

uses(RefreshDatabase::class);

/*
 * Phase 9, lot L12 — scénario de recette 19 : demande de remise ; push au super admin, sans
 * montant dans le texte ; approbation depuis le téléphone (la notification ouvre la
 * demande) ; push à l'agence. Plus le conflit « déjà traitée » quand la demande a été
 * tranchée ailleurs. Services de push simulés (Http::fake) ; textes lus sur les messages
 * réellement remis au canal webpush. Rendu à 390 px vérifié au navigateur (rapport du lot).
 */

const SA_PHONE = 'https://fcm.googleapis.com/fcm/send/telephone-sa';
const AGENT_PHONE = 'https://fcm.googleapis.com/fcm/send/telephone-agence';

beforeEach(function () {
    customersFoundByAllUsers();
    CarbonImmutable::setTestNow('2027-03-01 08:00');
    Http::fake(['*' => Http::response('', 201)]);

    $this->superAdmin = withTwoFactor(userWithProfile(Role::SuperAdmin));
    $admin = withTwoFactor(userWithProfile(Role::Admin));
    $this->sousse = Agency::factory()->create(['code' => 'SOU', 'name' => 'Sousse']);
    $this->agent = userWithProfile(Role::AgencyUser, ['agency_id' => $this->sousse->id]);

    $category = VehicleCategory::factory()->create(['code' => 'CIT', 'name' => 'Citadine']);
    $season = app(SaveSeason::class)->handle(null, ['name' => 'Année 2027', 'starts_on' => '2027-01-01', 'ends_on' => '2027-12-31'], $admin);
    app(SaveRatePlan::class)->handle(null, [
        'vehicle_category_id' => $category->id, 'season_id' => $season->id, 'agency_id' => null,
        'valid_from' => '2027-01-01', 'valid_to' => null, 'is_active' => true,
        'lines' => [['min_days' => 1, 'max_days' => null, 'daily_amount' => '100,000']],
    ], $admin);
    $vehicle = Vehicle::factory()->create(['agency_id' => $this->sousse->id, 'vehicle_category_id' => $category->id])->refresh();
    foreach (['insurance', 'technical_inspection'] as $type) {
        VehicleDocument::query()->create(['vehicle_id' => $vehicle->id, 'type' => $type, 'valid_from' => '2027-01-01', 'valid_until' => '2027-12-31']);
    }
    $customer = Customer::factory()->create(['origin_agency_id' => $this->sousse->id, 'first_name' => 'Amel', 'last_name' => 'Trabelsi']);

    pushDevice($this->superAdmin, SA_PHONE);
    pushDevice($this->agent, AGENT_PHONE);

    // Pushs réellement remis au canal webpush : [destinataire, notification].
    $this->pushed = collect();
    Event::listen(NotificationSent::class, function (NotificationSent $event): void {
        if ($event->channel === WebPushChannel::class) {
            $this->pushed->push([$event->notifiable, $event->notification]);
        }
    });

    $this->reservation = app(SaveReservation::class)->handle(null, [
        'customer_id' => $customer->id, 'agency_id' => $this->sousse->id, 'vehicle_category_id' => $category->id,
        'vehicle_id' => $vehicle->id, 'starts_at' => '2027-03-10 09:00', 'ends_at' => '2027-03-13 09:00',
        'discount_amount' => '45,500', 'discount_reason' => 'Client fidèle, troisième location',
    ], $this->agent);
    $this->request = ApprovalRequest::query()->sole();
});

afterEach(fn () => CarbonImmutable::setTestNow());

/** Titre, texte et lien du push tels que remis au service. */
function pushText(AviatorNotification $notification, $notifiable): string
{
    $message = $notification->toWebPush($notifiable, $notification)->toArray();

    return $message['title'].' '.$message['body'].' '.$message['data']['url'];
}

function requestsTo(string $endpoint): int
{
    return count(Http::recorded(fn (Request $request): bool => $request->url() === $endpoint));
}

it('déroule le scénario 19 : remise demandée, push sans montant, approbation au téléphone, push à l’agence', function (): void {
    // 1. Push au super admin, sans montant, client, motif ni numéro.
    [$recipient, $notification] = $this->pushed->sole();
    $text = pushText($notification, $recipient);

    expect($recipient->is($this->superAdmin))->toBeTrue()
        ->and($notification)->toBeInstanceOf(ApprovalRequestedNotification::class)
        ->and(requestsTo(SA_PHONE))->toBe(1)
        ->and($text)->not->toContain('45')->not->toContain('Trabelsi')->not->toContain('fidèle')->not->toContain($this->reservation->number);

    // 2. Le push ouvre directement la demande.
    $url = $notification->toWebPush($recipient, $notification)->toArray()['data']['url'];
    $this->actingAs($this->superAdmin)->get($url)->assertOk()->assertSee('Remise au-delà du seuil')->assertSee('Approuver');

    // 3. Approbation, confirmation dans la fenêtre (panneau du bas sur smartphone).
    Livewire::actingAs($this->superAdmin)->test(ViewApprovalRequest::class, ['record' => $this->request->getKey()])
        ->callAction('approve')
        ->assertHasNoActionErrors()
        ->assertNotified('Remise approuvée');

    expect($this->request->refresh()->status)->toBe(ApprovalStatus::Approved);

    // 4. Push à l'agence qui a demandé, générique lui aussi.
    [$agencyRecipient, $decision] = $this->pushed->last();
    expect($agencyRecipient->is($this->agent))->toBeTrue()
        ->and($decision)->toBeInstanceOf(ApprovalDecidedNotification::class)
        ->and(requestsTo(AGENT_PHONE))->toBe(1)
        ->and(pushText($decision, $agencyRecipient))->not->toContain('45')->not->toContain('Trabelsi');
});

it('exige le motif d’un refus, depuis la fiche de la demande', function (): void {
    Livewire::actingAs($this->superAdmin)->test(ViewApprovalRequest::class, ['record' => $this->request->getKey()])
        ->callAction('reject', data: ['comment' => ''])
        ->assertHasActionErrors(['comment' => 'required']);

    expect($this->request->refresh()->status)->toBe(ApprovalStatus::Pending)
        ->and(requestsTo(AGENT_PHONE))->toBe(0);
});

it('signale une demande déjà traitée ailleurs et rafraîchit la fiche, sans seconde décision', function (): void {
    $phone = Livewire::actingAs($this->superAdmin)->test(ViewApprovalRequest::class, ['record' => $this->request->getKey()]);

    // Tranchée entre-temps sur l'ordinateur.
    Livewire::actingAs($this->superAdmin)->test(ViewApprovalRequest::class, ['record' => $this->request->getKey()])->callAction('approve');

    $phone->callAction('reject', data: ['comment' => 'Remise trop élevée pour ce client'])
        ->assertNotified('Cette demande a déjà été traitée')
        ->assertActionHidden('reject')
        ->assertActionHidden('approve');

    expect($this->request->refresh()->status)->toBe(ApprovalStatus::Approved)
        ->and(requestsTo(AGENT_PHONE))->toBe(1);
});
