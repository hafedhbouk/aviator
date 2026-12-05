<?php

use App\Domain\Approvals\Actions\DecideApproval;
use App\Domain\Approvals\Exceptions\ApprovalException;
use App\Domain\Crm\Actions\AddRecommendation;
use App\Domain\Crm\CustomerRiskGate;
use App\Enums\ApprovalType;
use App\Enums\RecommendationLevel;
use App\Filament\Resources\CustomerRecommendations\CustomerRecommendationResource;
use App\Filament\Resources\CustomerRecommendations\Pages\ListCustomerRecommendations;
use App\Filament\Resources\Customers\CustomerResource;
use App\Filament\Resources\Customers\Pages\ViewCustomer;
use App\Filament\Widgets\ApprovalQueue;
use App\Filament\Widgets\RecommendationDecisions;
use App\Models\Agency;
use App\Models\ApprovalRequest;
use App\Models\Customer;
use App\Models\CustomerRecommendation;
use App\Support\Authorization\Role;
use Carbon\CarbonImmutable;
use Filament\Actions\Testing\TestAction;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Spatie\Activitylog\Models\Activity;

uses(RefreshDatabase::class);

/*
 * Écrans des recommandations (phase 7, lot L6) : « + Recommandation » et carte
 * « Recommandations » de la fiche (BO-Client-Fiche), page « Recommandations et liste
 * noire » (BO-Recos) avec les décisions du super admin, file du tableau de bord.
 * Règles : RecommendationTest.
 */

beforeEach(function () {
    CarbonImmutable::setTestNow('2027-03-10 09:00');

    $this->tunis = Agency::factory()->create(['code' => 'TUN', 'name' => 'Tunis']);
    $this->djerba = Agency::factory()->create(['code' => 'DJE', 'name' => 'Djerba']);
    $this->superAdmin = withTwoFactor(userWithProfile(Role::SuperAdmin));
    $this->admin = withTwoFactor(userWithProfile(Role::Admin));
    $this->agentTunis = userWithProfile(Role::AgencyUser, ['agency_id' => $this->tunis->id]);
    $this->agentDjerba = userWithProfile(Role::AgencyUser, ['agency_id' => $this->djerba->id]);

    $this->customer = Customer::factory()->create(['first_name' => 'Walid', 'last_name' => 'Saïdi', 'origin_agency_id' => $this->tunis->id]);
    customerFoundBy($this->customer, $this->agentTunis);
});

afterEach(fn () => CarbonImmutable::setTestNow());

function proposeBlacklist(): ApprovalRequest
{
    app(AddRecommendation::class)->handle(test()->customer, ['level' => 'blacklist', 'reason_code' => 'unpaid', 'comment' => 'Chèque de caution rejeté le 14/11/2026'], test()->agentTunis);

    return ApprovalRequest::query()->withoutGlobalScopes()->where('type', ApprovalType::Blacklist->value)->sole();
}

// --- Fiche client ---------------------------------------------------------------------------

it('propose la liste noire depuis la fiche, et affiche la vigilance et l\'historique', function () {
    $this->actingAs($this->agentTunis);

    Livewire::test(ViewCustomer::class, ['record' => $this->customer->getRouteKey()])
        ->callAction('recommend', ['level' => 'blacklist', 'reason_code' => 'unpaid', 'comment' => 'Chèque de caution rejeté le 14/11/2026'])
        ->assertHasNoFormErrors()
        ->assertNotified('Liste noire proposée au super admin.');

    expect(app(CustomerRiskGate::class)->levelOf($this->customer))->toBe(RecommendationLevel::Watch);

    $this->get(CustomerResource::getUrl('view', ['record' => $this->customer]))
        ->assertOk()
        ->assertSee('Client en vigilance')
        ->assertSee('Liste noire proposée par l&#039;agence de Tunis le 10/03/2027 : Impayé', false)
        ->assertSee('historique en ajout seul · RG-16')
        ->assertSee('Impayé : Chèque de caution rejeté le 14/11/2026')
        ->assertSee('Proposition en attente du super admin')
        ->assertSee('Niveau par défaut.');
});

it('enregistre aussitôt une recommandation qui n\'est pas une liste noire', function () {
    $this->actingAs($this->agentTunis);

    Livewire::test(ViewCustomer::class, ['record' => $this->customer->getRouteKey()])
        ->callAction('recommend', ['level' => 'recommended', 'reason_code' => 'no_incident'])
        ->assertNotified('Recommandation enregistrée.');

    expect(CustomerRecommendation::query()->sole()->level)->toBe(RecommendationLevel::Recommended);
});

it('affiche le refus du domaine sans rien enregistrer (sortie de liste noire par une agence, Q66)', function () {
    app(AddRecommendation::class)->handle($this->customer, ['level' => 'blacklist', 'reason_code' => 'unpaid'], $this->superAdmin);
    $this->actingAs($this->agentTunis);

    Livewire::test(ViewCustomer::class, ['record' => $this->customer->getRouteKey()])
        ->callAction('recommend', ['level' => 'standard', 'reason_code' => 'no_incident'])
        ->assertNotified('Client sur liste noire : seul le super admin peut changer son niveau (Q66).');

    expect(CustomerRecommendation::query()->count())->toBe(1);
});

// --- Page « Recommandations et liste noire » ------------------------------------------------

it('montre à l\'agence la répartition et les dernières recommandations, sans décision ni recherche de client', function () {
    app(AddRecommendation::class)->handle($this->customer, ['level' => 'recommended', 'reason_code' => 'no_incident'], $this->superAdmin);
    proposeBlacklist();
    $this->actingAs($this->agentDjerba);

    $this->get(CustomerRecommendationResource::getUrl())
        ->assertOk()
        ->assertSee('Recommandations et liste noire')
        ->assertSee('Partagées entre les 4 agences')
        ->assertSee('Dernières recommandations · 4 agences')
        ->assertSee('Walid Saïdi')
        ->assertSee('Location sans incident')
        ->assertDontSee('attendent votre décision')
        ->assertDontSee('attend votre décision');

    $page = Livewire::test(ListCustomerRecommendations::class);
    $page->assertCanSeeTableRecords(CustomerRecommendation::query()->where('status', 'effective')->get());

    // Pas de recherche sur le nom (RG-14) ; le nom ne mène pas à une fiche que Djerba ne peut pas ouvrir (D60).
    expect($page->instance()->getTable()->isSearchable())->toBeFalse()
        ->and(RecommendationDecisions::canView())->toBeFalse();
    $page->assertTableColumnStateSet('customer_name', 'Walid Saïdi', CustomerRecommendation::query()->where('status', 'effective')->sole());
    expect(CustomerRecommendationResource::canOpen($this->customer))->toBeFalse()
        // Afficher la liste ne journalise aucun refus d'accès (aucune fiche demandée).
        ->and(Activity::query()->where('event', 'access_denied')->count())->toBe(0);

    // Tunis, qui a retrouvé le client, a le lien vers la fiche.
    $this->actingAs($this->agentTunis);
    expect(CustomerRecommendationResource::canOpen($this->customer))->toBeTrue();
});

it('compte les clients par niveau, proposition en attente comptée en vigilance (Q65)', function () {
    Customer::factory()->count(3)->create(['origin_agency_id' => $this->djerba->id]);
    proposeBlacklist();
    $this->actingAs($this->superAdmin);

    $distribution = collect(Livewire::test(ListCustomerRecommendations::class)->instance()->distribution())
        ->mapWithKeys(fn (array $slice): array => [$slice['level']->value => $slice['count']])->all();

    expect($distribution)->toBe(['recommended' => 0, 'standard' => 3, 'watch' => 1, 'blacklist' => 0]);
});

it('laisse le super admin valider la liste noire depuis la page, décision de la session affichée', function () {
    $request = proposeBlacklist();
    $this->actingAs($this->superAdmin);

    $this->get(CustomerRecommendationResource::getUrl())
        ->assertOk()
        ->assertSee('demande attend votre décision')
        ->assertSee('Proposition de liste noire')
        ->assertSee('Proposée par l&#039;agence de Tunis le 10/03/2027 à 09:00', false)
        ->assertSee('Valider la liste noire');

    Livewire::test(RecommendationDecisions::class)
        ->callAction(TestAction::make('approve')->arguments(['request' => $request->id, 'type' => 'blacklist']), ['comment' => null])
        ->assertNotified()
        ->assertSee('Décisions de cette session')
        ->assertSee('Liste noire validée · Walid Saïdi')
        ->assertSee('Aucune demande en attente');

    expect(app(CustomerRiskGate::class)->isBlacklisted($this->customer))->toBeTrue();
});

it('refuse une proposition depuis la page, motif obligatoire', function () {
    $request = proposeBlacklist();
    $this->actingAs($this->superAdmin);

    Livewire::test(RecommendationDecisions::class)
        ->callAction(TestAction::make('reject')->arguments(['request' => $request->id]), ['comment' => ''])
        ->assertHasActionErrors(['comment' => 'required']);

    Livewire::test(RecommendationDecisions::class)
        ->callAction(TestAction::make('reject')->arguments(['request' => $request->id]), ['comment' => 'Faits insuffisants pour une liste noire'])
        ->assertSee('Proposition de liste noire refusée · Walid Saïdi');

    expect(app(CustomerRiskGate::class)->levelOf($this->customer))->toBeNull();
});

it('réserve les décisions au super admin, même par un appel direct au composant', function () {
    $request = proposeBlacklist();
    $this->actingAs($this->admin);

    $this->get(CustomerRecommendationResource::getUrl())->assertOk()->assertDontSee('Valider la liste noire');

    // Le composant refuse de s'ouvrir (canView, 403) ; le domaine refuse aussi (DecideApproval).
    Livewire::test(RecommendationDecisions::class)->assertForbidden();
    expect(fn () => app(DecideApproval::class)->approve($request, $this->admin))
        ->toThrow(ApprovalException::class);

    expect($request->refresh()->isPending())->toBeTrue()
        ->and(app(CustomerRiskGate::class)->isBlacklisted($this->customer))->toBeFalse();

    app(DecideApproval::class)->approve($request, $this->superAdmin);
    expect(app(CustomerRiskGate::class)->isBlacklisted($this->customer))->toBeTrue();
});

it('présente la proposition dans la file d\'approbations du tableau de bord (J-09)', function () {
    proposeBlacklist();
    $this->actingAs($this->superAdmin);

    Livewire::test(ApprovalQueue::class)
        ->assertSee('Liste noire')
        ->assertSee('Walid Saïdi · Proposition de liste noire')
        ->assertSee('Impayé : Chèque de caution rejeté le 14/11/2026');
});
