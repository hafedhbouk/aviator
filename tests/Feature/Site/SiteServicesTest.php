<?php

use App\Domain\Site\Actions\PublishSitePage;
use App\Domain\Site\Actions\SaveSitePage;
use App\Domain\Site\SiteContent;
use App\Enums\ContactSubject;
use App\Enums\ServiceIcon;
use App\Enums\SitePageKey;
use App\Filament\Resources\SitePages\Pages\EditSitePage;
use App\Models\Agency;
use App\Models\SitePage;
use App\Settings\OnlineSettings;
use App\Support\Authorization\Role;
use App\Support\Files\PublicFiles;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;

/*
 * Refonte du site public, lot R5 : page « Nos services » en cartes (icône de la liste fixe, lien
 * « Demander un devis » avec son sujet, Q128), pages des agences et du contact en pleine largeur.
 * Le message lui-même (bonne agence, aucune fiche client) : SiteContactTest.
 */

uses(RefreshDatabase::class);

beforeEach(function () {
    Filament::setCurrentPanel(Filament::getPanel('admin'));
    Storage::fake(PublicFiles::DISK);
    $this->superAdmin = withTwoFactor(userWithProfile(Role::SuperAdmin));
    $this->sousse = Agency::factory()->create(['code' => 'SOU', 'name' => 'Sousse', 'city' => 'Sousse', 'phone' => '73 225 410', 'address' => 'Avenue Hédi Chaker']);
    r5Settings();
});

function r5Settings(bool $site = true, bool $form = true, bool $area = false): void
{
    $settings = app(OnlineSettings::class);
    $settings->site_enabled = $site;
    $settings->site_contact_enabled = $form;
    $settings->enabled = $area;
    $settings->save();
}

function r5Url(string $path = ''): string
{
    return 'http://'.config('aviator.client.domain').'/'.$path;
}

function r5Services(array $blocks): SitePage
{
    $page = SitePage::query()->where('key', SitePageKey::Services->value)->sole();
    $page = app(SaveSitePage::class)->handle($page, ['title' => 'Nos services', 'intro' => 'Tout pour votre location.', 'blocks' => $blocks], test()->superAdmin);

    return app(PublishSitePage::class)->publish($page, test()->superAdmin);
}

// --- Nos services -------------------------------------------------------------------------

it('montre une carte par service, avec son icône et un devis au bon sujet', function () {
    r5Services([
        ['title' => 'Location longue durée', 'text' => 'Au mois ou à l\'année.', 'icon' => 'calendar', 'subject' => 'longue-duree'],
        ['title' => 'Boîte automatique', 'text' => 'Plusieurs catégories.', 'icon' => 'gearbox'],
    ]);

    $html = $this->get(r5Url('services'))->assertOk()
        ->assertSee('Tout pour votre location.')
        ->assertSeeInOrder(['Location longue durée', 'Demander un devis', 'Boîte automatique', 'Un besoin particulier'])
        ->getContent();

    expect(substr_count($html, 'Demander un devis'))->toBe(1)
        ->and($html)->toContain('href="'.r5Url('contact').'?sujet=longue-duree#ecrire"')
        ->and($html)->toContain('aria-describedby="service-1"');

    $page = SitePage::query()->where('key', SitePageKey::Services->value)->sole();
    $blocks = SiteContent::fromArray($page->published)->blocks;
    expect($blocks[0]['icon'])->toBe(ServiceIcon::Calendar)->and($blocks[0]['subject'])->toBe(ContactSubject::LongTerm)
        ->and($blocks[1]['icon'])->toBe(ServiceIcon::Gearbox)->and($blocks[1]['subject'])->toBeNull();

    // Le lien mène au formulaire, sujet déjà choisi.
    $this->get(r5Url('contact').'?sujet=longue-duree')->assertOk()->assertSee('<option value="longue-duree" selected>', false);
});

it('montre les icônes des services sur l\'accueil', function () {
    r5Services([['title' => 'Transferts', 'text' => 'Aéroport et hôtel.', 'icon' => 'plane', 'subject' => 'transfert']]);

    $this->get(r5Url())->assertOk()->assertSeeInOrder(['id="services"', '<svg', 'Transferts'], false);
});

it('refuse une icône ou un sujet hors liste, et les ignore sur les autres pages', function () {
    foreach ([['icon' => 'fusee'], ['subject' => 'vente']] as $invalid) {
        expect(fn () => r5Services([['title' => 'Service', 'text' => 'Texte.', ...$invalid]]))->toThrow(ValidationException::class);
    }

    $about = SitePage::query()->where('key', SitePageKey::About->value)->sole();
    $about = app(SaveSitePage::class)->handle($about, ['title' => 'À propos', 'blocks' => [['title' => 'Histoire', 'text' => 'Texte.', 'icon' => 'calendar', 'subject' => 'autre']]], $this->superAdmin);
    expect($about->draft['blocks'][0]['icon'])->toBeNull()->and($about->draft['blocks'][0]['subject'])->toBeNull();
});

it('choisit l\'icône et le sujet dans l\'écran du super admin', function () {
    $page = SitePage::query()->where('key', SitePageKey::Services->value)->sole();
    $this->actingAs($this->superAdmin);

    Livewire::test(EditSitePage::class, ['record' => $page->getRouteKey()])
        ->fillForm(['title' => 'Nos services', 'intro' => null, 'blocks' => [['title' => 'Avec chauffeur', 'text' => 'Sur demande.', 'icon' => 'driver', 'subject' => 'chauffeur']]])
        ->callAction('publish')
        ->assertHasNoFormErrors();

    $this->get(r5Url('services'))->assertOk()->assertSee('Avec chauffeur')
        ->assertSee(r5Url('contact').'?sujet=chauffeur#ecrire', false);
});

// --- Agences et contact en pleine largeur ---------------------------------------------------

it('présente les agences et le contact en pleine largeur, site ouvert', function () {
    $this->get(r5Url('agences'))->assertOk()
        ->assertSee('Adresses, téléphones, lieux de départ et de retour')
        ->assertSee(r5Url('agences/SOU'), false);

    $this->get(r5Url('agences/SOU'))->assertOk()
        ->assertSeeInOrder(['Fil d', 'Nos agences', 'Location de voitures à Sousse', 'Avenue Hédi Chaker', 'Lieux et horaires', 'Nos catégories à Sousse'], false)
        ->assertSee('Appeler 73 225 410');

    $this->get(r5Url('contact'))->assertOk()
        ->assertSeeInOrder(['Écrire à une agence', 'Sujet', 'Nos coordonnées', 'Agence de Sousse'])
        ->assertSee(r5Url('agences/SOU'), false);
});

it('garde les pages de l\'espace client sur une colonne quand le site est fermé', function () {
    r5Settings(site: false, area: true);

    $this->get(r5Url('agences'))->assertOk()->assertSee('Agences et horaires')
        ->assertDontSee('Fil d', false)->assertDontSee(r5Url('agences/SOU'), false);
    $this->get(r5Url('contact'))->assertOk()->assertDontSee('Nos coordonnées')->assertDontSee('Écrire à une agence');
    $this->get(r5Url('agences/SOU'))->assertNotFound();
});

it('donne les téléphones quand le formulaire est fermé', function () {
    r5Settings(form: false);

    $this->get(r5Url('contact'))->assertOk()->assertDontSee('Écrire à une agence')
        ->assertSee('appelez l\'agence de votre choix')->assertSee('Nos coordonnées');
});
