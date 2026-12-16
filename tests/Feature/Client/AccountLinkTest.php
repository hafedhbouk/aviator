<?php

use App\Domain\Crm\AccountLinkBoard;
use App\Domain\Crm\Actions\ReviewAccountLink;
use App\Domain\Crm\Exceptions\CrmException;
use App\Domain\CustomerPortal\Accounts\AccountLinks;
use App\Enums\CustomerLinkStatus;
use App\Enums\CustomerRequestStatus;
use App\Enums\CustomerRequestType;
use App\Filament\Pages\CustomerLinkRequestsPage;
use App\Filament\Pages\Today\TodayBoard;
use App\Models\Agency;
use App\Models\Customer;
use App\Models\CustomerAccount;
use App\Models\CustomerRequest;
use App\Models\Driver;
use App\Notifications\Client\AccountLinkNotification;
use App\Notifications\CustomerLinkRequestNotification;
use App\Settings\OnlineSettings;
use App\Support\Authorization\Role;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;

/*
 * Phase 11, lot L3 : rattachement d'un compte en ligne à une fiche existante (L-02, D112).
 * Fiche de Sfax : CIN 08412456 ; conducteur de la fiche : permis 12/345678. Comparaison en
 * aveugle par les empreintes HMAC, même réponse qu'une fiche corresponde ou non, rattachement
 * seulement après validation par l'agence de la fiche.
 */

uses(RefreshDatabase::class);

beforeEach(function () {
    Filament::setCurrentPanel(Filament::getPanel('admin'));
    Notification::fake();

    $settings = app(OnlineSettings::class);
    $settings->enabled = true;
    $settings->save();

    $this->sfax = Agency::factory()->create(['code' => 'SFX', 'name' => 'Sfax', 'city' => 'Sfax']);
    $this->sousse = Agency::factory()->create(['code' => 'SOU', 'name' => 'Sousse', 'city' => 'Sousse']);
    $this->agent = userWithProfile(Role::AgencyUser, ['agency_id' => $this->sfax->id]);
    $this->agentSousse = userWithProfile(Role::AgencyUser, ['agency_id' => $this->sousse->id]);

    $this->customer = Customer::factory()->create([
        'origin_agency_id' => $this->sfax->id, 'first_name' => 'Amel', 'last_name' => 'Trabelsi', 'id_document_number' => '08412456',
    ]);
    Driver::query()->create([
        'customer_id' => $this->customer->id, 'first_name' => 'Amel', 'last_name' => 'Trabelsi', 'license_number' => '12/345678',
    ]);
    $this->account = CustomerAccount::factory()->create(['name' => 'Amel Trabelsi', 'email_verified_at' => now()]);
});

function linkUrl(string $path = '/compte/rattachement'): string
{
    return 'http://client.aviator.test'.$path;
}

function linkSubmit(CustomerAccount $account, string $number): CustomerAccount
{
    test()->actingAs($account, 'customer')
        ->post(linkUrl(), [AccountLinks::FIELD => $number])
        ->assertRedirect(route('client.link'));

    return $account->fresh() ?? $account;
}

function linkOpenRequest(): CustomerRequest
{
    return CustomerRequest::query()->withoutGlobalScopes()->where('type', CustomerRequestType::Link->value)->sole();
}

/** Page du client sans ce qui change d'une requête à l'autre (jeton CSRF). */
function linkPage(CustomerAccount $account): string
{
    $html = (string) test()->actingAs($account, 'customer')->get(linkUrl())->assertOk()->getContent();

    return (string) preg_replace('/(name="_token" value="|name="csrf-token" content=")[^"]+/', '$1', $html);
}

it('donne la même réponse qu\'une fiche corresponde ou non, sans révéler la fiche', function () {
    // Un écran du back-office rendu juste avant, dans le même processus, laisserait Livewire ajouter ses scripts.
    Livewire::flushState();
    $other = CustomerAccount::factory()->create(['name' => 'Amel Trabelsi', 'email_verified_at' => now()]);

    $matched = linkSubmit($this->account, '0841 2456');
    $unknown = linkSubmit($other, '99999999');

    expect($matched->link_status)->toBe(CustomerLinkStatus::Requested)
        ->and($unknown->link_status)->toBe(CustomerLinkStatus::Requested)
        ->and($matched->customer_id)->toBeNull()
        ->and($unknown->customer_id)->toBeNull()
        // Ni le numéro, ni sa forme normalisée : seulement l'empreinte.
        ->and($matched->getRawOriginal('link_document_hash'))->toHaveLength(64)->not->toContain('08412456')
        ->and(linkPage($matched))->toBe(linkPage($unknown))
        ->and(linkPage($matched))->toContain(e("Si une fiche correspond, l'agence vérifie qu'il s'agit bien de vous"))
        ->not->toContain('Trabelsi »')
        ->and(CustomerRequest::query()->withoutGlobalScopes()->count())->toBe(1);

    $request = linkOpenRequest();
    expect($request->customer_account_id)->toBe($this->account->id)
        ->and($request->customer_id)->toBe($this->customer->id)
        ->and($request->agency_id)->toBe($this->sfax->id)
        ->and($request->payload)->toBe(['matched_by' => AccountLinks::MATCHED_ID_DOCUMENT]);

    Notification::assertSentTo($this->agent, CustomerLinkRequestNotification::class);
    Notification::assertNotSentTo($this->agentSousse, CustomerLinkRequestNotification::class);
    Notification::assertNothingSentTo($matched);
});

it('retrouve aussi la fiche par le permis d\'un conducteur, quelle que soit la saisie', function () {
    linkSubmit($this->account, '12 345 678');

    expect(linkOpenRequest()->customer_id)->toBe($this->customer->id)
        ->and(linkOpenRequest()->payload)->toBe(['matched_by' => AccountLinks::MATCHED_LICENSE]);
});

it('ne retrouve ni une fiche anonymisée, ni une fiche déjà rattachée à un autre compte', function () {
    $this->customer->forceFill(['anonymized_at' => now()])->save();
    linkSubmit($this->account, '08412456');
    expect(CustomerRequest::query()->withoutGlobalScopes()->count())->toBe(0);

    $this->customer->forceFill(['anonymized_at' => null])->save();
    CustomerAccount::factory()->create(['customer_id' => $this->customer->id]);
    $other = CustomerAccount::factory()->create();
    expect(linkSubmit($other, '08412456')->link_status)->toBe(CustomerLinkStatus::Requested)
        ->and(CustomerRequest::query()->withoutGlobalScopes()->count())->toBe(0);
});

it('n\'accepte qu\'une demande à la fois : un nouvel essai en vérification ne fait rien', function () {
    linkSubmit($this->account, '99999999');
    linkSubmit($this->account->fresh(), '08412456');

    expect(CustomerRequest::query()->withoutGlobalScopes()->count())->toBe(0)
        ->and(linkPage($this->account->fresh()))->toContain('Demande de rattachement envoyée')
        ->not->toContain('name="'.AccountLinks::FIELD.'"');
});

it('refuse un numéro trop court, sans rien enregistrer', function () {
    $this->actingAs($this->account, 'customer')
        ->post(linkUrl(), [AccountLinks::FIELD => '12'])
        ->assertSessionHasErrors(AccountLinks::FIELD);

    expect($this->account->fresh()?->link_status)->toBe(CustomerLinkStatus::None);
});

it('ne rattache qu\'après la validation de l\'agence de la fiche, qui prévient le client', function () {
    linkSubmit($this->account, '08412456');

    // Avant la validation : aucune location de la fiche n'est lisible.
    expect($this->account->fresh()?->customer_id)->toBeNull();

    $linked = app(ReviewAccountLink::class)->accept(linkOpenRequest(), $this->agent);

    expect($linked->customer_id)->toBe($this->customer->id)
        ->and($linked->link_status)->toBe(CustomerLinkStatus::Verified)
        ->and(linkOpenRequest()->status)->toBe(CustomerRequestStatus::Accepted)
        ->and(linkOpenRequest()->handled_by)->toBe($this->agent->id)
        ->and(linkPage($linked))->toContain('Votre compte est rattaché à votre fiche client.');

    Notification::assertSentTo($linked, AccountLinkNotification::class, fn (AccountLinkNotification $notice): bool => $notice->event === AccountLinkNotification::VERIFIED);
});

it('réserve la décision à l\'agence de la fiche', function () {
    linkSubmit($this->account, '08412456');
    $request = linkOpenRequest();

    expect(fn () => app(ReviewAccountLink::class)->accept($request, $this->agentSousse))->toThrow(CrmException::class)
        ->and(fn () => app(ReviewAccountLink::class)->refuse($request, 'Pas chez nous', $this->agentSousse))->toThrow(CrmException::class)
        ->and($request->fresh()?->status)->toBe(CustomerRequestStatus::Open)
        ->and($this->account->fresh()?->customer_id)->toBeNull();

    $this->actingAs($this->agentSousse, 'web');
    expect(app(AccountLinkBoard::class)->open())->toHaveCount(0);

    $this->actingAs($this->agent, 'web');
    expect(app(AccountLinkBoard::class)->open())->toHaveCount(1);
});

it('refuse avec un motif gardé au back-office ; le client peut refaire une demande', function () {
    linkSubmit($this->account, '08412456');

    expect(fn () => app(ReviewAccountLink::class)->refuse(linkOpenRequest(), 'Non', $this->agent))->toThrow(ValidationException::class);

    app(ReviewAccountLink::class)->refuse(linkOpenRequest(), 'Identité non confirmée au téléphone', $this->agent);

    $account = $this->account->fresh();
    expect($account?->link_status)->toBe(CustomerLinkStatus::Refused)
        ->and($account?->customer_id)->toBeNull()
        ->and(linkOpenRequest()->refusal_reason)->toBe('Identité non confirmée au téléphone')
        ->and(AccountLinks::canRequest($account))->toBeTrue()
        ->and(linkPage($account))->not->toContain('Identité non confirmée')->toContain('name="'.AccountLinks::FIELD.'"');

    Notification::assertSentTo($account, AccountLinkNotification::class, fn (AccountLinkNotification $notice): bool => $notice->event === AccountLinkNotification::REFUSED);
});

it('ne fusionne rien : compte relié entre-temps à une autre fiche, validation refusée', function () {
    linkSubmit($this->account, '08412456');
    $created = Customer::factory()->create(['origin_agency_id' => $this->sfax->id]);
    $this->account->forceFill(['customer_id' => $created->id])->save();

    expect(fn () => app(ReviewAccountLink::class)->accept(linkOpenRequest(), $this->agent))->toThrow(ValidationException::class)
        ->and($this->account->fresh()?->customer_id)->toBe($created->id)
        ->and(linkOpenRequest()->status)->toBe(CustomerRequestStatus::Open);
});

it('valide depuis la page des rattachements, annoncée dans « Aujourd\'hui »', function () {
    linkSubmit($this->account, '08412456');
    $this->actingAs($this->agent, 'web');

    expect(app(TodayBoard::class)->linkRequests())->toBe(1);

    Livewire::test(CustomerLinkRequestsPage::class)
        ->assertSee('Amel Trabelsi')
        ->assertSee($this->account->email)
        ->callAction('accept', arguments: ['request' => linkOpenRequest()->ulid])
        ->assertNotified('Compte rattaché à la fiche. Client prévenu.');

    expect($this->account->fresh()?->customer_id)->toBe($this->customer->id)
        ->and(app(TodayBoard::class)->linkRequests())->toBe(0);
});

it('mène à l\'étape 3 après l\'inscription, et la montre depuis « Mon compte »', function () {
    $this->actingAs($this->account, 'customer')
        ->get(linkUrl('/compte/rattachement?etape=3'))
        ->assertOk()
        ->assertSee('Étape 3 sur 3 · facultatif')
        ->assertSee('Retrouver mes locations')
        ->assertSee('Passer cette étape');
    $this->post(linkUrl('/compte/rattachement?etape=3'), [AccountLinks::FIELD => '99999999'])
        ->assertRedirect(route('client.link', ['etape' => 3]));

    $this->actingAs($this->account, 'customer')
        ->get(linkUrl('/compte'))
        ->assertOk()
        ->assertSee(route('client.link'), false);

    auth('customer')->logout();
    $this->get(linkUrl())->assertRedirect(route('client.login'));
});
