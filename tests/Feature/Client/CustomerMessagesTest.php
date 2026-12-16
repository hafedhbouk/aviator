<?php

use App\Domain\Crm\Actions\RecordInteraction;
use App\Domain\Crm\Actions\ReplyToCustomerMessage;
use App\Domain\Crm\CustomerMessageBoard;
use App\Domain\Crm\Exceptions\CrmException;
use App\Domain\CustomerPortal\Messages\MyMessages;
use App\Enums\ComplaintStatus;
use App\Enums\ContractStatus;
use App\Enums\CustomerMessageStatus;
use App\Enums\CustomerMessageType;
use App\Enums\InteractionType;
use App\Enums\ReservationStatus;
use App\Filament\Pages\CustomerFollowUpPage;
use App\Models\Agency;
use App\Models\Complaint;
use App\Models\Customer;
use App\Models\CustomerAccount;
use App\Models\CustomerInteraction;
use App\Models\CustomerMessage;
use App\Models\VehicleCategory;
use App\Notifications\Client\CustomerMessageNotification;
use App\Notifications\OnlineMessageNotification;
use App\Settings\OnlineSettings;
use App\Support\Authorization\Role;
use Carbon\CarbonImmutable;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;

/*
 * Phase 11, lot L13 : messages et réclamations de l'espace client (C-Messages, L-18). Le
 * 10/03/2027 ; fiche d'Amel Trabelsi, d'origine Sousse, contrat CTR-2027-00209 à Sfax.
 * L'agent de Sfax répond ; l'agent de Sousse ne voit pas les fils de Sfax (RG-13).
 * Aides : MyRentalsTest (rentalContract, rentalReservation : test()->category, test()->sousse).
 */

uses(RefreshDatabase::class);

beforeEach(function () {
    Filament::setCurrentPanel(Filament::getPanel('admin'));
    Notification::fake();
    CarbonImmutable::setTestNow('2027-03-10 09:00');

    $settings = app(OnlineSettings::class);
    $settings->enabled = true;
    $settings->save();

    $this->sousse = Agency::factory()->create(['code' => 'SOU', 'name' => 'Sousse', 'city' => 'Sousse']);
    $this->sfax = Agency::factory()->create(['code' => 'SFX', 'name' => 'Sfax', 'city' => 'Sfax']);
    $this->agentSfax = userWithProfile(Role::AgencyUser, ['agency_id' => $this->sfax->id, 'name' => 'Karim Agent']);
    $this->agentSousse = userWithProfile(Role::AgencyUser, ['agency_id' => $this->sousse->id]);
    $this->category = VehicleCategory::factory()->create(['code' => 'CIT', 'name' => 'Citadine']);

    $this->customer = Customer::factory()->create(['origin_agency_id' => $this->sousse->id, 'first_name' => 'Amel', 'last_name' => 'Trabelsi']);
    $this->account = CustomerAccount::factory()->create(['name' => 'Amel Trabelsi', 'customer_id' => $this->customer->id, 'email_verified_at' => now()]);
    $this->contract = rentalContract($this->customer, $this->sfax, ContractStatus::Closed, '2027-02-21 09:00', '2027-02-26 09:00', ['number' => 'CTR-2027-00209']);

    $this->other = Customer::factory()->create(['origin_agency_id' => $this->sousse->id]);
    $this->otherAccount = CustomerAccount::factory()->create(['customer_id' => $this->other->id, 'email_verified_at' => now()]);
    $this->otherContract = rentalContract($this->other, $this->sfax, ContractStatus::Closed, '2027-02-01 09:00', '2027-02-03 09:00');

    $this->actingAs($this->account, 'customer');
});

afterEach(fn () => CarbonImmutable::setTestNow());

function msgUrl(string $path = '/compte/messages'): string
{
    return 'http://client.aviator.test'.$path;
}

/** @param array<string, string> $overrides */
function msgSend(array $overrides = []): CustomerMessage
{
    return app(MyMessages::class)->send(test()->account, $overrides + [
        MyMessages::FIELD_TYPE => CustomerMessageType::Complaint->value,
        MyMessages::FIELD_RENTAL => 'c:'.test()->contract->ulid,
        MyMessages::FIELD_SUBJECT => 'Siège enfant mal fixé au départ',
        MyMessages::FIELD_BODY => 'Le siège enfant n\'était pas bien fixé au départ.',
    ]);
}

it('envoie une réclamation à l\'agence du contrat : interaction, réclamation et alerte de l\'agence', function () {
    $this->post(msgUrl(), [
        'type' => 'complaint', 'location' => 'c:'.$this->contract->ulid,
        'objet' => 'Siège enfant mal fixé au départ', 'message' => 'Le siège enfant n\'était pas bien fixé au départ.',
    ])->assertRedirect();

    $message = CustomerMessage::query()->withoutGlobalScopes()->sole();
    $interaction = CustomerInteraction::query()->withoutGlobalScopes()->sole();
    $complaint = Complaint::query()->withoutGlobalScopes()->sole();

    expect($message->agency_id)->toBe($this->sfax->id)
        ->and($message->contract_id)->toBe($this->contract->id)
        ->and($message->status)->toBe(CustomerMessageStatus::Sent)
        ->and($message->replies)->toHaveCount(1)
        ->and($message->replies->first()?->fromCustomer())->toBeTrue()
        ->and($interaction->type)->toBe(InteractionType::Complaint)
        ->and($interaction->user_id)->toBeNull()
        ->and($interaction->agency_id)->toBe($this->sfax->id)
        ->and($complaint->status)->toBe(ComplaintStatus::Open)
        ->and($complaint->assigned_to)->toBeNull()
        ->and($complaint->due_on?->toDateString())->not->toBeNull()
        ->and($message->complaint_id)->toBe($complaint->id);

    Notification::assertSentTo($this->agentSfax, OnlineMessageNotification::class);
    Notification::assertNotSentTo($this->agentSousse, OnlineMessageNotification::class);

    $this->get(msgUrl())->assertOk()
        ->assertSee('Mes demandes')
        ->assertSee('Réclamation · Contrat CTR-2027-00209')
        ->assertSee('Siège enfant mal fixé au départ')
        ->assertSee('Envoyée le 10/03/2027')
        ->assertSee('◌');
});

it('envoie une question sans location à l\'agence d\'origine, sans ouvrir de réclamation', function () {
    $message = msgSend([MyMessages::FIELD_TYPE => 'question', MyMessages::FIELD_RENTAL => '', MyMessages::FIELD_SUBJECT => 'Retour à Djerba ?']);

    expect($message->agency_id)->toBe($this->sousse->id)
        ->and(Complaint::query()->withoutGlobalScopes()->count())->toBe(0)
        ->and(CustomerInteraction::query()->withoutGlobalScopes()->sole()->type)->toBe(InteractionType::Online);

    Notification::assertSentTo($this->agentSousse, OnlineMessageNotification::class);
    Notification::assertNotSentTo($this->agentSfax, OnlineMessageNotification::class);
});

it('refuse la location d\'un autre client, une demande de modification sans réservation et un texte vide', function () {
    expect(fn () => msgSend([MyMessages::FIELD_RENTAL => 'c:'.$this->otherContract->ulid]))
        ->toThrow(ValidationException::class, 'Location inconnue')
        ->and(fn () => msgSend([MyMessages::FIELD_TYPE => 'change']))
        ->toThrow(ValidationException::class, 'Choisissez la réservation à modifier.')
        ->and(fn () => msgSend([MyMessages::FIELD_BODY => '']))
        ->toThrow(ValidationException::class);

    $reservation = rentalReservation($this->customer, ReservationStatus::Confirmed, '2027-03-20 10:00', '2027-03-22 10:00');
    $message = msgSend([MyMessages::FIELD_TYPE => 'change', MyMessages::FIELD_RENTAL => 'r:'.$reservation->ulid]);

    expect($message->reservation_id)->toBe($reservation->id)
        ->and($message->agency_id)->toBe($this->sousse->id)
        ->and(CustomerMessage::query()->withoutGlobalScopes()->count())->toBe(1);
});

it('ne montre au client que ses fils ; un fil d\'un autre client répond 404', function () {
    $mine = msgSend();
    $this->actingAs($this->otherAccount, 'customer');
    $theirs = app(MyMessages::class)->send($this->otherAccount, [
        'type' => 'question', 'location' => '', 'objet' => 'Question confidentielle', 'message' => 'Texte privé',
    ]);

    $this->get(msgUrl())->assertOk()->assertSee('Question confidentielle')->assertDontSee('Siège enfant');
    $this->post(msgUrl('/compte/messages/'.$mine->ulid.'/reponse'), ['message' => 'Intrus'])->assertNotFound();

    $this->actingAs($this->account, 'customer');
    $this->get(msgUrl())->assertDontSee('Question confidentielle');
    expect($theirs->replies()->count())->toBe(1)->and($mine->replies()->count())->toBe(1);
});

it('l\'agence répond : le client lit « Agence de Sfax », jamais le nom de l\'agent, et la pastille compte la réponse', function () {
    $message = msgSend();

    $this->actingAs($this->agentSfax, 'web');
    Livewire::test(CustomerFollowUpPage::class)
        ->assertSee('Messages en ligne (L-18)')
        ->assertSee('Amel Trabelsi')
        ->assertSee('Siège enfant mal fixé au départ')
        ->callAction('reply', data: ['body' => 'Merci, le siège a été contrôlé.', 'resolve' => false], arguments: ['message' => $message->id])
        ->assertNotified('Réponse envoyée au client.');

    expect($message->fresh()?->status)->toBe(CustomerMessageStatus::Answered);
    Notification::assertSentTo($this->account, CustomerMessageNotification::class, fn (CustomerMessageNotification $n): bool => $n->event === CustomerMessageNotification::ANSWERED);

    $this->actingAs($this->account, 'customer');
    expect(app(MyMessages::class)->unreadCount())->toBe(1);

    $page = $this->get(msgUrl('/compte/locations'))->assertOk();
    expect((string) $page->getContent())->toContain('non lu');

    $this->get(msgUrl())->assertOk()
        ->assertSee('Merci, le siège a été contrôlé.')
        ->assertSee('Agence de Sfax · 10/03', false)
        ->assertSee('Réponse de l\'agence de Sfax · 10/03/2027')
        ->assertSee('Nouvelle réponse')
        ->assertDontSee('Karim Agent');

    expect(app(MyMessages::class)->unreadCount())->toBe(0);
    $this->get(msgUrl())->assertDontSee('Nouvelle réponse');
});

it('le client répond dans un fil ouvert : il repasse « Envoyée » et l\'agence est prévenue', function () {
    $message = msgSend();
    app(ReplyToCustomerMessage::class)->handle($message, 'Pouvez-vous préciser ?', false, $this->agentSfax);
    Notification::fake();

    $this->post(msgUrl('/compte/messages/'.$message->ulid.'/reponse'), ['message' => 'Le siège arrière gauche.'])
        ->assertRedirect(route('client.messages', ['fil' => $message->ulid]));

    expect($message->fresh()?->status)->toBe(CustomerMessageStatus::Sent)
        ->and($message->replies()->count())->toBe(3);
    Notification::assertSentTo($this->agentSfax, OnlineMessageNotification::class);
});

it('clore la demande traite la réclamation liée ; le client ne peut plus répondre dans ce fil', function () {
    $message = msgSend();

    app(ReplyToCustomerMessage::class)->handle($message, 'Le siège a été contrôlé et la vérification ajoutée.', true, $this->agentSfax);

    $complaint = Complaint::query()->withoutGlobalScopes()->sole();
    expect($message->fresh()?->status)->toBe(CustomerMessageStatus::Resolved)
        ->and($complaint->status)->toBe(ComplaintStatus::Resolved)
        ->and($complaint->resolved_at)->not->toBeNull()
        ->and(CustomerInteraction::query()->withoutGlobalScopes()->sole()->follow_up)->toBe('Le siège a été contrôlé et la vérification ajoutée.');
    Notification::assertSentTo($this->account, CustomerMessageNotification::class, fn (CustomerMessageNotification $n): bool => $n->event === CustomerMessageNotification::RESOLVED);

    $this->post(msgUrl('/compte/messages/'.$message->ulid.'/reponse'), ['message' => 'Encore une chose'])
        ->assertSessionHasErrors(['message'], null, 'reply');
    expect($message->replies()->count())->toBe(2);

    $this->get(msgUrl())->assertSee('Résolue')->assertSee('Demande close');

    $this->actingAs($this->agentSfax, 'web');
    expect(app(CustomerMessageBoard::class)->open())->toHaveCount(0)
        ->and(fn () => app(ReplyToCustomerMessage::class)->handle($message->fresh(), 'Re', false, $this->agentSfax))
        ->toThrow(ValidationException::class, 'Cette demande est déjà close.');
});

it('l\'agent d\'une autre agence ne voit ni ne répond aux fils de Sfax (RG-13)', function () {
    $message = msgSend();

    $this->actingAs($this->agentSousse, 'web');
    expect(app(CustomerMessageBoard::class)->open())->toHaveCount(0);
    Livewire::test(CustomerFollowUpPage::class)->assertSee('Aucun message en attente')->assertDontSee('Siège enfant');

    expect(fn () => app(ReplyToCustomerMessage::class)->handle($message, 'Intrusion', false, $this->agentSousse))
        ->toThrow(CrmException::class);
    expect($message->replies()->count())->toBe(1);
});

it('un compte sans fiche ne peut pas écrire', function () {
    $lonely = CustomerAccount::factory()->create(['customer_id' => null, 'email_verified_at' => now()]);
    $this->actingAs($lonely, 'customer');

    $this->get(msgUrl())->assertOk()->assertSee('Messages après votre première réservation')->assertDontSee('+ Nouveau message');
    $this->get(msgUrl('/compte/messages/nouveau'))->assertRedirect(route('client.messages'));
    $this->post(msgUrl(), ['type' => 'question', 'objet' => 'Test', 'message' => 'Test'])->assertSessionHasErrors('message');

    expect(CustomerMessage::query()->withoutGlobalScopes()->count())->toBe(0);
});

it('le formulaire propose les locations du client seulement', function () {
    rentalReservation($this->customer, ReservationStatus::Confirmed, '2027-03-20 10:00', '2027-03-22 10:00');

    $this->get(msgUrl('/compte/messages/nouveau'))->assertOk()
        ->assertSee('Contrat CTR-2027-00209')
        ->assertSee('Réservation RES-2027-', false)
        ->assertSee('Modifier une réservation')
        ->assertDontSee($this->otherContract->number);
});

it('le type « Message en ligne » est réservé à l\'espace client : refusé au comptoir', function () {
    customerFoundBy($this->customer, $this->agentSousse);
    $this->actingAs($this->agentSousse, 'web');

    expect(fn () => app(RecordInteraction::class)->handle($this->customer, [
        'type' => InteractionType::Online->value, 'subject' => 'Test', 'body' => 'Test',
    ], $this->agentSousse))->toThrow(ValidationException::class)
        ->and(InteractionType::counterTypes())->not->toContain(InteractionType::Online);
});
