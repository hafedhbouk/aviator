<?php

use App\Enums\RecommendationLevel;
use App\Enums\RecommendationStatus;
use App\Filament\Pages\CustomerSearchPage;
use App\Filament\Resources\Customers\CustomerResource;
use App\Filament\Resources\Reservations\Pages\CreateReservation;
use App\Filament\Resources\Reservations\ReservationResource;
use App\Models\Agency;
use App\Models\Customer;
use App\Models\CustomerRecommendation;
use App\Models\CustomerSearchGrant;
use App\Models\Driver;
use App\Support\Authorization\Role;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Spatie\Activitylog\Models\Activity;

uses(RefreshDatabase::class);

/*
 * Page « Rechercher un client » (phase 7, lot L2, BO-CRM-Recherche, K-04, K-05, K-10,
 * RG-14, D24, D40, D60).
 */

beforeEach(function () {
    CarbonImmutable::setTestNow('2027-03-10 09:00');

    $this->sfax = Agency::factory()->create(['code' => 'SFX', 'name' => 'Sfax']);
    $this->sousse = Agency::factory()->create(['code' => 'SOU', 'name' => 'Sousse']);
    $this->superAdmin = withTwoFactor(userWithProfile(Role::SuperAdmin));
    $this->admin = withTwoFactor(userWithProfile(Role::Admin));
    $this->agentSfax = userWithProfile(Role::AgencyUser, ['agency_id' => $this->sfax->id]);
    $this->agentSousse = userWithProfile(Role::AgencyUser, ['agency_id' => $this->sousse->id]);

    $this->customer = Customer::factory()->create([
        'first_name' => 'Mohamed', 'last_name' => 'Ben Salah', 'phone' => '98 765 432', 'email' => 'mohamed@example.tn',
        'address' => '12 rue de la Liberté', 'id_document_type' => 'cin', 'id_document_number' => '08412456', 'origin_agency_id' => $this->sfax->id,
    ]);
    Driver::query()->create([
        'customer_id' => $this->customer->id, 'first_name' => 'Mohamed', 'last_name' => 'Ben Salah',
        'license_number' => '12/345678', 'license_expires_on' => '2031-05-31',
    ]);
});

afterEach(fn () => CarbonImmutable::setTestNow());

it('ouvre la page aux trois profils, avec l\'état initial et sans liste de clients', function (string $who) {
    $this->actingAs($this->{$who})->get(CustomerSearchPage::getUrl())
        ->assertOk()
        ->assertSee('Rechercher un client')
        ->assertSee('Recherche exacte uniquement : aucune liste complète ni export pour les agences (K-04, RG-14)')
        ->assertSee('Saisissez un numéro de pièce, de permis, un téléphone ou le nom exact')
        ->assertSee('+ Nouveau client')
        ->assertSee('role="radiogroup"', false)
        ->assertDontSee('Mohamed')
        ->assertDontSee('Démonstration');
})->with(['superAdmin', 'admin', 'agentSfax']);

it('trouve le client par chacun des critères et affiche une carte limitée au contrat', function (string $criterion, string $value) {
    $this->actingAs($this->agentSousse);

    Livewire::test(CustomerSearchPage::class)
        ->set('criterion', $criterion)
        ->set('value', $value)
        ->call('search')
        ->assertHasNoErrors()
        ->assertSee('Mohamed Ben Salah')
        ->assertSee('MS')
        ->assertSee('Particulier')
        ->assertSee('agence d\'origine Sfax', false)
        ->assertSee('Permis')
        ->assertSee('…5678')
        ->assertSee('31/05/2031')
        ->assertSee('Ouvrir la fiche')
        ->assertSee('Nouvelle réservation')
        // Aucune coordonnée ni numéro complet (RG-14).
        ->assertDontSee('98 765 432')
        ->assertDontSee('mohamed@example.tn')
        ->assertDontSee('rue de la Liberté')
        ->assertDontSee('08412456')
        ->assertDontSee('12/345678');

    // La recherche ouvre la fiche à son auteur (D60).
    expect(CustomerSearchGrant::query()->where('user_id', $this->agentSousse->id)->where('customer_id', $this->customer->id)->exists())->toBeTrue();
    $this->get(CustomerResource::getUrl('view', ['record' => $this->customer]))->assertOk();
})->with([
    'pièce' => ['id_document', '0841 2456'],
    'permis' => ['license', '12 / 345678'],
    'téléphone' => ['phone', '+216 98765432'],
    'nom exact, autre ordre' => ['name', 'ben salah MOHAMED'],
]);

it('refuse une recherche sans valeur et ne trouve rien sur un nom partiel', function () {
    $this->actingAs($this->agentSfax);

    Livewire::test(CustomerSearchPage::class)
        ->set('criterion', 'name')
        ->set('value', '   ')
        ->call('search')
        ->assertHasErrors(['value'])
        ->assertSee('Saisissez une valeur exacte : aucun résultat sans critère.')
        ->set('value', 'Ben Salah')
        ->call('search')
        ->assertHasNoErrors()
        ->assertSee('Aucun client trouvé')
        ->assertSee('+ Créer ce client')
        ->assertDontSee('Mohamed');

    expect(Activity::query()->where('event', 'customer_search')->count())->toBe(1)
        ->and(CustomerSearchGrant::query()->count())->toBe(0);
});

it('ignore un critère falsifié', function () {
    $this->actingAs($this->agentSfax);

    Livewire::test(CustomerSearchPage::class)
        ->set('criterion', 'email')
        ->set('value', '08412456')
        ->call('search')
        ->assertSet('criterion', 'id_document')
        ->assertSee('Mohamed Ben Salah');
});

it('affiche l\'alerte de vigilance saisie par une autre agence, dans toutes les agences (K-10)', function () {
    // Saisie par l'agence de Sfax (écran des recommandations au lot L6) : ligne posée directement.
    CustomerRecommendation::query()->create([
        'customer_id' => $this->customer->id, 'author_id' => $this->agentSfax->id, 'agency_id' => $this->sfax->id,
        'level' => RecommendationLevel::Watch, 'reason_code' => 'late_return', 'status' => RecommendationStatus::Effective,
    ]);

    $this->actingAs($this->agentSousse);

    Livewire::test(CustomerSearchPage::class)
        ->set('value', '08412456')
        ->call('search')
        ->assertSee('Client en vigilance')
        ->assertSee('Motif factuel saisi par l\'agence de Sfax le 10/03/2027', false)
        ->assertSee('Alerte visible dans les 4 agences (K-10)')
        ->assertSee('Vigilance');
});

it('crée un nouveau client au comptoir et affiche sa carte', function () {
    $this->actingAs($this->agentSfax);

    Livewire::test(CustomerSearchPage::class)
        ->callAction('newCustomer', [
            'type' => 'individual', 'first_name' => 'Leila', 'last_name' => 'Gharbi', 'id_document_type' => 'cin', 'id_document_number' => '07654321',
        ])
        ->assertHasNoActionErrors()
        ->assertSee('Leila Gharbi')
        ->assertSee('Client créé.');

    $created = Customer::query()->where('last_name', 'Gharbi')->sole();

    expect($created->origin_agency_id)->toBe($this->sfax->id);
    $this->get(CustomerResource::getUrl('view', ['record' => $created]))->assertOk();
});

it('refuse de créer un doublon : la fiche existante est affichée (D40, K-05)', function () {
    $this->actingAs($this->agentSousse);

    Livewire::test(CustomerSearchPage::class)
        ->callAction('newCustomer', [
            'type' => 'individual', 'first_name' => 'Momo', 'last_name' => 'Salah', 'id_document_type' => 'cin', 'id_document_number' => '0841-2456',
        ])
        ->assertSee('Client déjà connu : aucune nouvelle fiche, la fiche existante est affichée.')
        ->assertSee('Mohamed Ben Salah');

    expect(Customer::query()->count())->toBe(1);
});

it('refuse la création sans pièce ni permis (D40)', function () {
    $this->actingAs($this->agentSfax);

    Livewire::test(CustomerSearchPage::class)
        ->callAction('newCustomer', ['type' => 'individual', 'first_name' => 'Sans', 'last_name' => 'Papiers', 'phone' => '22 000 000'])
        ->assertNotified('Création refusée : saisissez au moins le numéro de la pièce d\'identité ou celui du permis (D40).');

    expect(Customer::query()->count())->toBe(1);
});

it('prépare la nouvelle réservation avec le client trouvé, jamais avec un numéro deviné', function () {
    $this->actingAs($this->agentSousse);

    // Sans recherche : le paramètre est ignoré.
    Livewire::withQueryParams(['client' => $this->customer->id])->test(CreateReservation::class)
        ->assertSchemaStateSet(['customer_id' => null]);

    Livewire::test(CustomerSearchPage::class)->set('value', '08412456')->call('search');

    expect(ReservationResource::getUrl('create', ['client' => $this->customer->id]))->toContain('client='.$this->customer->id);

    Livewire::withQueryParams(['client' => $this->customer->id])->test(CreateReservation::class)
        ->assertSchemaStateSet(['customer_id' => $this->customer->id]);
});

it('ajoute l\'onglet « Recherche » du super admin et « Clients » de l\'agence sur smartphone, avec des cibles tactiles de 48 px', function () {
    $this->actingAs($this->superAdmin)->get(CustomerSearchPage::getUrl())
        ->assertOk()
        ->assertSeeInOrder(['av-tabbar', 'Accueil', 'Approbations', 'Recherche', 'Rentabilité', 'Plus'], false)
        // Smartphone (390 px) : champ et boutons de 48 px, formulaire en colonne, pastilles défilantes.
        ->assertSee('h-12 w-full', false)
        ->assertSee('flex flex-col gap-3 md:flex-row', false)
        ->assertSee('overflow-x-auto', false);

    $this->actingAs($this->agentSfax)->get(CustomerSearchPage::getUrl())
        ->assertSeeInOrder(['av-tabbar', 'Aujourd’hui', 'Planning', 'Réservations', 'Clients', 'Plus'], false);
});
