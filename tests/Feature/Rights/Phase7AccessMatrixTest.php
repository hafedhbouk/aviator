<?php

use App\Domain\Crm\Actions\RecordFollowUp;
use App\Domain\Crm\Actions\RecordInteraction;
use App\Domain\Crm\Actions\ScheduleFollowUp;
use App\Domain\Crm\Actions\UpdateComplaint;
use App\Domain\Crm\CustomerSegments;
use App\Domain\Crm\Exceptions\CrmException;
use App\Domain\Crm\FollowUpBoard;
use App\Domain\Crm\Import\CustomerImporter;
use App\Enums\ContractStatus;
use App\Enums\CustomerSegment;
use App\Filament\Pages\CustomerFollowUpPage;
use App\Filament\Pages\CustomerSearchPage;
use App\Filament\Pages\Settings\CrmSettingsPage;
use App\Filament\Pages\ToolsPage;
use App\Filament\Resources\CustomerRecommendations\CustomerRecommendationResource;
use App\Filament\Resources\Customers\CustomerResource;
use App\Models\Agency;
use App\Models\Complaint;
use App\Models\Contract;
use App\Models\Customer;
use App\Models\CustomerFollowUp;
use App\Models\CustomerInteraction;
use App\Models\User;
use App\Models\Vehicle;
use App\Models\VehicleCategory;
use App\Support\Authorization\Permission;
use App\Support\Authorization\Role;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Spatie\Activitylog\Models\Activity;

uses(RefreshDatabase::class);

/*
 * Droits de la phase 7 (lot L10) : matrice par profil sur les écrans de la relation client
 * (recherche, carnet, fiche, recommandations, suivi, import, réglages), capacités réservées
 * au super admin (carnet, export, segments, import, décision de liste noire), et documents
 * CRM d'une autre agence (interaction, réclamation, rappel) refusés à trois niveaux :
 * écran, policy, action de domaine. Les règles détaillées restent dans tests/Feature/Crm.
 */

beforeEach(function () {
    CarbonImmutable::setTestNow('2027-03-10 09:00');

    $this->sfax = Agency::factory()->create(['code' => 'SFX', 'name' => 'Sfax']);
    $this->sousse = Agency::factory()->create(['code' => 'SOU', 'name' => 'Sousse']);
    $this->users = [
        'super admin' => withTwoFactor(userWithProfile(Role::SuperAdmin)),
        'admin' => withTwoFactor(userWithProfile(Role::Admin)),
        'agent de Sfax' => userWithProfile(Role::AgencyUser, ['agency_id' => $this->sfax->id]),
    ];
    $this->agentSousse = userWithProfile(Role::AgencyUser, ['agency_id' => $this->sousse->id]);

    // Fiches ouvertes par un document actif (D60) : contrat en cours dans l'agence.
    $this->sfaxClient = Customer::factory()->create(['first_name' => 'Nadia', 'last_name' => 'Chebbi', 'origin_agency_id' => $this->sfax->id]);
    $this->sousseClient = Customer::factory()->create(['first_name' => 'Walid', 'last_name' => 'Saïdi', 'origin_agency_id' => $this->sousse->id]);
    // Ni document ni recherche : seul le super admin l'ouvre.
    $this->stranger = Customer::factory()->create(['first_name' => 'Rania', 'last_name' => 'Ayari', 'origin_agency_id' => $this->sousse->id]);
    p7MatrixContract($this->sfaxClient, $this->sfax, 1);
    p7MatrixContract($this->sousseClient, $this->sousse, 2);

    // Documents CRM de Sousse : réclamation et rappel saisis par l'agent de Sousse.
    $this->actingAs($this->agentSousse);
    $this->sousseInteraction = app(RecordInteraction::class)->handle($this->sousseClient, [
        'type' => 'call_out', 'subject' => 'Relance retour', 'body' => 'Retour prévu, véhicule non rendu.',
    ], $this->agentSousse);
    $this->sousseComplaint = app(RecordInteraction::class)->handle($this->sousseClient, [
        'type' => 'complaint', 'subject' => 'Frais contestés', 'body' => 'Conteste deux jours facturés.',
    ], $this->agentSousse)->complaint;
    $this->sousseFollowUp = app(ScheduleFollowUp::class)->forCustomer($this->sousseClient, [
        'note' => 'Rappeler pour le renouvellement', 'assigned_to' => $this->agentSousse->id, 'due_on' => '2027-03-12',
    ], $this->agentSousse);
    auth()->logout();
});

afterEach(fn () => CarbonImmutable::setTestNow());

function p7MatrixContract(Customer $customer, Agency $agency, int $n): Contract
{
    $vehicle = Vehicle::factory()->create(['agency_id' => $agency->id, 'vehicle_category_id' => VehicleCategory::factory()->create()->id]);

    return Contract::query()->withoutGlobalScopes()->create([
        'number' => "CT-MAT-000{$n}", 'agency_id' => $agency->id, 'return_agency_id' => $agency->id,
        'vehicle_id' => $vehicle->id, 'vehicle_category_id' => $vehicle->vehicle_category_id, 'customer_id' => $customer->id,
        'starts_at' => '2027-03-09 09:00', 'ends_at' => '2027-03-12 09:00', 'departed_at' => '2027-03-09 09:00',
        'status' => ContractStatus::Active, 'mileage_policy' => Contract::MILEAGE_UNLIMITED, 'fuel_policy' => Contract::FUEL_SAME_LEVEL,
        'daily_rate_amount' => '100.000', 'rental_amount' => '300.000', 'options_amount' => '0.000', 'total_amount' => '300.000',
        'quote' => [], 'deposit_expected_amount' => '500.000',
    ]);
}

/**
 * Code HTTP attendu pour chaque écran : super admin, admin, agent de Sfax.
 *
 * @return array<string, array{callable(): string, int, int, int}>
 */
function phase7Screens(): array
{
    return [
        'rechercher un client' => [fn () => CustomerSearchPage::getUrl(), 200, 200, 200],
        // Le carnet répond à tous, avec l'état « accès refusé » hors super admin (scénario 13).
        'carnet d\'adresses' => [fn () => CustomerResource::getUrl('index'), 200, 200, 200],
        'fiche d\'un client de Sfax (contrat en cours)' => [fn () => CustomerResource::getUrl('view', ['record' => test()->sfaxClient]), 200, 200, 200],
        'fiche d\'un client de Sousse (contrat en cours)' => [fn () => CustomerResource::getUrl('view', ['record' => test()->sousseClient]), 200, 200, 404],
        'fiche d\'un client sans document ni recherche' => [fn () => CustomerResource::getUrl('view', ['record' => test()->stranger]), 200, 404, 404],
        'recommandations et liste noire' => [fn () => CustomerRecommendationResource::getUrl('index'), 200, 200, 200],
        'suivi clients' => [fn () => CustomerFollowUpPage::getUrl(), 200, 200, 200],
        'import des clients' => [fn () => ToolsPage::getUrl(), 200, 403, 403],
        'réglages de la relation client' => [fn () => CrmSettingsPage::getUrl(), 200, 403, 403],
    ];
}

it('applique la matrice des écrans de la phase 7 à chaque profil', function (string $profile, int $column) {
    $this->actingAs($this->users[$profile]);
    $failures = [];

    foreach (phase7Screens() as $screen => $expected) {
        $status = $this->get($expected[0]())->baseResponse->getStatusCode();

        if ($status !== $expected[$column]) {
            $failures[] = "{$screen} : {$status} au lieu de {$expected[$column]}";
        }
    }

    expect($failures)->toBe([]);
})->with([
    'super admin' => ['super admin', 1],
    'admin' => ['admin', 2],
    'agent de Sfax' => ['agent de Sfax', 3],
]);

it('réserve au super admin le carnet, l\'export, les segments, l\'import et la décision de liste noire', function (string $profile, bool $expected) {
    $user = $this->users[$profile];

    expect([
        'carnet' => $user->can(Permission::CustomersAddressBook->value),
        'export complet' => $user->can(Permission::CustomersExport->value),
        'segments' => CustomerSegments::allowed($user),
        'import' => CustomerImporter::allowed($user),
        'décision d\'approbation (liste noire)' => $user->can(Permission::ApprovalsDecide->value),
        'réglages' => $user->can(Permission::SettingsManage->value),
    ])->toBe(array_fill_keys(['carnet', 'export complet', 'segments', 'import', 'décision d\'approbation (liste noire)', 'réglages'], $expected))
        // Tous les profils voient les noms dans les listes métier (recherche, fiche, BO-Recos).
        ->and($user->can(Permission::CustomersViewNames->value))->toBeTrue();
})->with([
    'super admin' => ['super admin', true],
    'admin' => ['admin', false],
    'agent de Sfax' => ['agent de Sfax', false],
]);

it('ne montre les coordonnées du carnet et les segments qu\'au super admin', function (string $profile, bool $sees) {
    $this->actingAs($this->users[$profile]);

    $carnet = $this->get(CustomerResource::getUrl('index'));
    $sees ? $carnet->assertSee('Rania Ayari') : $carnet->assertDontSee('Rania Ayari');

    $page = Livewire::test(CustomerFollowUpPage::class);
    $sees
        ? $page->assertSee('Segments (K-16)')->assertActionVisible('segmentFollowUp')
        : $page->assertDontSee('Segments (K-16)')->assertActionHidden('segmentFollowUp');
})->with([
    'super admin' => ['super admin', true],
    'admin' => ['admin', false],
    'agent de Sfax' => ['agent de Sfax', false],
]);

// --- Documents CRM d'une autre agence ---------------------------------------------------------

it('refuse à l\'agent de Sfax la réclamation, l\'interaction et le rappel de Sousse au niveau de la policy', function () {
    $agent = $this->users['agent de Sfax'];

    expect($agent->can('view', $this->sousseComplaint))->toBeFalse()
        ->and($agent->can('update', $this->sousseComplaint))->toBeFalse()
        ->and($agent->can('view', $this->sousseInteraction))->toBeFalse()
        ->and($agent->can('update', $this->sousseInteraction))->toBeFalse()
        ->and($agent->can('view', $this->sousseFollowUp))->toBeFalse()
        ->and($agent->can('update', $this->sousseFollowUp))->toBeFalse()
        // Le siège lit et traite les réclamations des 4 agences ; un rappel reste à son responsable.
        ->and($this->users['admin']->can('update', $this->sousseComplaint))->toBeTrue()
        ->and($this->users['admin']->can('update', $this->sousseFollowUp))->toBeFalse()
        ->and($this->users['super admin']->can('update', $this->sousseFollowUp))->toBeTrue()
        // Personne ne supprime une interaction, une réclamation ou un rappel (ajout seul).
        ->and($this->users['super admin']->can('delete', $this->sousseComplaint))->toBeFalse()
        ->and($this->users['super admin']->can('delete', $this->sousseInteraction))->toBeFalse()
        ->and($this->users['super admin']->can('delete', $this->sousseFollowUp))->toBeFalse();
});

it('refuse à l\'agent de Sfax chaque action du domaine sur un client ou un document de Sousse, sans rien écrire', function (Closure $action) {
    $this->actingAs($this->users['agent de Sfax']);
    $before = [CustomerInteraction::query()->withoutGlobalScopes()->count(), Complaint::query()->withoutGlobalScopes()->count(), CustomerFollowUp::query()->count()];

    expect(fn () => $action($this->users['agent de Sfax']))->toThrow(CrmException::class);

    expect([CustomerInteraction::query()->withoutGlobalScopes()->count(), Complaint::query()->withoutGlobalScopes()->count(), CustomerFollowUp::query()->count()])->toBe($before)
        ->and($this->sousseComplaint->refresh()->status->value)->toBe('open')
        ->and($this->sousseFollowUp->refresh()->done_at)->toBeNull()
        ->and($this->sousseInteraction->refresh()->follow_up)->toBeNull();
})->with([
    'interaction sur un client de Sousse' => [fn (User $u) => app(RecordInteraction::class)->handle(test()->sousseClient, ['type' => 'visit', 'subject' => 'Passage', 'body' => 'Demande de devis.'], $u)],
    'traitement de la réclamation de Sousse' => [fn (User $u) => app(UpdateComplaint::class)->handle(test()->sousseComplaint, ['status' => 'in_progress', 'assigned_to' => $u->id], $u)],
    'suite donnée à l\'interaction de Sousse' => [fn (User $u) => app(RecordFollowUp::class)->handle(test()->sousseInteraction, 'Rappelé le client', $u)],
    'rappel sur un client de Sousse' => [fn (User $u) => app(ScheduleFollowUp::class)->forCustomer(test()->sousseClient, ['note' => 'Rappeler', 'assigned_to' => $u->id, 'due_on' => '2027-03-12'], $u)],
    'rappel pour un segment' => [fn (User $u) => app(ScheduleFollowUp::class)->forSegment(CustomerSegment::Inactive, ['note' => 'Relancer', 'assigned_to' => $u->id, 'due_on' => '2027-03-12'], $u)],
    'rappel de Sousse coché' => [fn (User $u) => app(FollowUpBoard::class)->toggle(test()->sousseFollowUp, true, $u)],
]);

it('journalise le refus de la fiche d\'un client de Sousse ouverte par l\'agent de Sfax (D60)', function () {
    $this->actingAs($this->users['agent de Sfax'])
        ->get(CustomerResource::getUrl('view', ['record' => $this->sousseClient]))
        ->assertNotFound();

    $refusal = Activity::query()->where('log_name', 'customer_access')->where('event', 'access_denied')->sole();

    expect($refusal->causer_id)->toBe($this->users['agent de Sfax']->id)
        ->and($refusal->getExtraProperty('customer_id'))->toBe($this->sousseClient->id);
});

it('ne montre à l\'agent de Sfax ni la réclamation ni le rappel de Sousse sur la page Suivi clients', function () {
    $this->actingAs($this->users['agent de Sfax']);

    Livewire::test(CustomerFollowUpPage::class)
        ->assertDontSee('Frais contestés')
        ->assertDontSee('Rappeler pour le renouvellement')
        ->assertSee('Aucune réclamation')
        ->assertSee('Aucun rappel');
});
