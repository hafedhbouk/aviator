<?php

use App\Domain\Setup\Actions\UpdateSettings;
use App\Domain\Setup\Exceptions\SetupException;
use App\Domain\Site\Actions\PublishSitePage;
use App\Domain\Site\Actions\SaveSiteOffer;
use App\Domain\Site\Actions\SaveSitePage;
use App\Domain\Site\PublicSite;
use App\Domain\Site\SiteException;
use App\Enums\SiteOfferStatus;
use App\Enums\SitePageKey;
use App\Enums\SitePageStatus;
use App\Filament\Resources\SiteOffers\Pages\ManageSiteOffers;
use App\Filament\Resources\SitePages\Pages\EditSitePage;
use App\Filament\Resources\SitePages\Pages\ListSitePages;
use App\Models\Agency;
use App\Models\CustomerAccount;
use App\Models\SiteOffer;
use App\Models\SitePage;
use App\Settings\OnlineSettings;
use App\Support\Authorization\Role;
use App\Support\Files\PublicFiles;
use Carbon\CarbonImmutable;
use Filament\Actions\Testing\TestAction;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use Spatie\Activitylog\Models\Activity;

/*
 * Site public (avenant D122), lot S1 : contenus gérés par le super admin (D127, D129),
 * aperçu, publication, journal, images contrôlées, ouverture séparée de l'espace client (D126).
 */

uses(RefreshDatabase::class);

beforeEach(function () {
    Filament::setCurrentPanel(Filament::getPanel('admin'));
    Storage::fake(PublicFiles::DISK);
    $this->superAdmin = withTwoFactor(userWithProfile(Role::SuperAdmin));
    $this->admin = withTwoFactor(userWithProfile(Role::Admin));
    $this->sousse = Agency::factory()->create(['code' => 'SOU', 'name' => 'Sousse', 'city' => 'Sousse', 'phone' => '73 225 410']);
});

function openSite(bool $site = true, bool $area = false): void
{
    $settings = app(OnlineSettings::class);
    $settings->site_enabled = $site;
    $settings->enabled = $area;
    $settings->save();
}

function sitePage(SitePageKey $key): SitePage
{
    return SitePage::query()->where('key', $key->value)->sole();
}

function siteUrl(string $path = ''): string
{
    return 'http://'.config('aviator.client.domain').'/'.$path;
}

/**
 * @return array<string, mixed>
 */
function pageData(array $overrides = []): array
{
    return array_merge([
        'title' => 'Nos services', 'intro' => 'Ce que nous proposons.',
        'blocks' => [['title' => 'Longue durée', 'text' => 'À partir d\'un mois.', 'image' => null]],
    ], $overrides);
}

/**
 * @return array<string, mixed>
 */
function offerData(array $overrides = []): array
{
    return array_merge(['title' => 'Week-end', 'text' => 'Du vendredi au lundi.', 'starts_on' => '2027-01-10', 'ends_on' => '2027-01-20'], $overrides);
}

function storedSiteImage(string $name = 'photo.jpg'): string
{
    return UploadedFile::fake()->image($name, 64, 40)->store(PublicFiles::SITE_DIRECTORY, PublicFiles::DISK);
}

// --- Contenus de départ ---------------------------------------------------------------

it('crée les cinq pages, non publiées, avec des textes provisoires impossibles à publier (Q119)', function () {
    openSite();

    expect(SitePage::query()->count())->toBe(count(SitePageKey::cases()));

    foreach (SitePageKey::cases() as $key) {
        expect(sitePage($key)->status())->toBe(SitePageStatus::Draft)
            ->and(app(PublicSite::class)->page($key))->toBeNull()
            ->and(fn () => app(PublishSitePage::class)->publish(sitePage($key), $this->superAdmin))
            ->toThrow(SiteException::class, '[À remplacer]');
    }
});

// --- Droits ---------------------------------------------------------------------------

it('réserve le site public au super admin, côté serveur', function () {
    $agent = userWithProfile(Role::AgencyUser, ['agency_id' => $this->sousse->id]);
    $offer = app(SaveSiteOffer::class)->handle(null, offerData(), $this->superAdmin);

    foreach ([$this->admin, $agent] as $user) {
        expect(fn () => app(SaveSitePage::class)->handle(sitePage(SitePageKey::Services), pageData(), $user))->toThrow(SiteException::class)
            ->and(fn () => app(PublishSitePage::class)->publish(sitePage(SitePageKey::Services), $user))->toThrow(SiteException::class)
            ->and(fn () => app(PublishSitePage::class)->withdraw(sitePage(SitePageKey::Services), $user))->toThrow(SiteException::class)
            ->and(fn () => app(SaveSiteOffer::class)->handle(null, offerData(), $user))->toThrow(SiteException::class)
            ->and(fn () => app(SaveSiteOffer::class)->setPublished($offer, true, $user))->toThrow(SiteException::class)
            ->and(fn () => app(UpdateSettings::class)->handle(app(OnlineSettings::class), ['site_enabled' => true], $user))->toThrow(SetupException::class);

        $this->actingAs($user);
        $this->get(route('filament.admin.parametrage.resources.site-pages.edit', ['record' => sitePage(SitePageKey::Services)]))->assertForbidden();
        $this->get(route('filament.admin.site.preview.page', ['page' => sitePage(SitePageKey::Services)->id]))->assertForbidden();
        $this->get(route('filament.admin.site.preview.offer', ['offer' => $offer->id]))->assertForbidden();
        $this->get(route('filament.admin.site.preview.image', ['path' => storedSiteImage()]))->assertForbidden();
    }

    expect(SiteOffer::query()->count())->toBe(1)->and(SiteOffer::query()->sole()->is_published)->toBeFalse()
        ->and($this->superAdmin->can('create', SitePage::class))->toBeFalse()
        ->and($this->superAdmin->can('delete', sitePage(SitePageKey::Services)))->toBeFalse()
        ->and($this->superAdmin->can('delete', $offer))->toBeFalse();
});

// --- Brouillon et publication -----------------------------------------------------------

it('ne montre jamais un brouillon au public, et publie en une fois', function () {
    openSite();
    $page = app(SaveSitePage::class)->handle(sitePage(SitePageKey::Services), pageData(), $this->superAdmin);
    expect(app(PublicSite::class)->page(SitePageKey::Services))->toBeNull();

    $page = app(PublishSitePage::class)->publish($page, $this->superAdmin);
    expect(app(PublicSite::class)->page(SitePageKey::Services)?->title)->toBe('Nos services')
        ->and($page->fresh()?->status())->toBe(SitePageStatus::Published)
        ->and($page->published_by)->toBe($this->superAdmin->id);

    $page = app(SaveSitePage::class)->handle($page, pageData(['title' => 'Titre en préparation']), $this->superAdmin);
    expect(app(PublicSite::class)->page(SitePageKey::Services)?->title)->toBe('Nos services')
        ->and($page->fresh()?->status())->toBe(SitePageStatus::Changed);

    app(PublishSitePage::class)->withdraw($page, $this->superAdmin);
    expect(app(PublicSite::class)->page(SitePageKey::Services))->toBeNull()
        ->and(sitePage(SitePageKey::Services)->draft['title'])->toBe('Titre en préparation');
});

it('ne montre aucun contenu publié tant que le site est fermé (D126)', function () {
    $page = app(SaveSitePage::class)->handle(sitePage(SitePageKey::Services), pageData(), $this->superAdmin);
    app(PublishSitePage::class)->publish($page, $this->superAdmin);
    $offer = app(SaveSiteOffer::class)->handle(null, offerData(), $this->superAdmin);
    $this->travelTo(CarbonImmutable::parse('2027-01-15 12:00'));
    app(SaveSiteOffer::class)->setPublished($offer, true, $this->superAdmin);

    openSite(site: false, area: true);
    expect(app(PublicSite::class)->page(SitePageKey::Services))->toBeNull()
        ->and(app(PublicSite::class)->offers(CarbonImmutable::today()))->toBe([]);
});

it('garde l\'ordre des blocs et refuse une structure hors limites', function () {
    $blocks = [['title' => 'B', 'text' => 'Deux.'], ['title' => 'A', 'text' => 'Un.']];
    $page = app(SaveSitePage::class)->handle(sitePage(SitePageKey::Home), pageData(['blocks' => $blocks]), $this->superAdmin);
    expect(array_column($page->fresh()->draft['blocks'], 'title'))->toBe(['B', 'A']);

    $tooMany = array_fill(0, SitePageKey::Home->maxBlocks() + 1, ['title' => 'A', 'text' => 'Un.']);

    foreach ([['title' => ' '], ['blocks' => $tooMany], ['blocks' => [['title' => '', 'text' => 'x']]], ['blocks' => [['title' => 'A', 'text' => str_repeat('a', 3001)]]]] as $invalid) {
        expect(fn () => app(SaveSitePage::class)->handle($page, pageData($invalid), $this->superAdmin))->toThrow(ValidationException::class);
    }

    $empty = app(SaveSitePage::class)->handle($page, pageData(['blocks' => []]), $this->superAdmin);
    expect(fn () => app(PublishSitePage::class)->publish($empty, $this->superAdmin))->toThrow(SiteException::class, 'au moins un bloc');
});

it('inscrit au journal d\'audit le brouillon, la publication et l\'ouverture du site', function () {
    $this->actingAs($this->superAdmin);
    $page = app(SaveSitePage::class)->handle(sitePage(SitePageKey::Services), pageData(), $this->superAdmin);
    app(PublishSitePage::class)->publish($page, $this->superAdmin);
    app(UpdateSettings::class)->handle(app(OnlineSettings::class), ['site_enabled' => true], $this->superAdmin);

    $entries = Activity::query()->where('subject_type', $page->getMorphClass())->where('subject_id', $page->id)->orderBy('id')->get();
    expect($entries)->toHaveCount(2)
        ->and($entries->pluck('causer_id')->unique()->all())->toBe([$this->superAdmin->id])
        ->and($entries[0]->properties['attributes'])->toHaveKey('draft')
        ->and($entries[1]->properties['attributes'])->toHaveKey('published')
        ->and(Activity::query()->where('event', 'settings_updated')->sole()->properties['attributes'])->toBe(['site_enabled' => true]);
});

// --- Offres (D129) ----------------------------------------------------------------------

it('montre une offre publiée entre ses dates incluses seulement', function (string $now, bool $visible, SiteOfferStatus $status) {
    openSite();
    $this->travelTo(CarbonImmutable::parse('2027-01-01 09:00'));
    $offer = app(SaveSiteOffer::class)->handle(null, offerData(), $this->superAdmin);
    $offer = app(SaveSiteOffer::class)->setPublished($offer, true, $this->superAdmin);

    $this->travelTo(CarbonImmutable::parse($now));
    expect(app(PublicSite::class)->offers(CarbonImmutable::today()))->toHaveCount($visible ? 1 : 0)
        ->and($offer->fresh()?->statusOn(CarbonImmutable::today()))->toBe($status);
})->with([
    'la veille' => ['2027-01-09 23:59', false, SiteOfferStatus::Scheduled],
    'le premier jour' => ['2027-01-10 00:00', true, SiteOfferStatus::Live],
    'le dernier jour' => ['2027-01-20 23:59', true, SiteOfferStatus::Live],
    'le lendemain' => ['2027-01-21 00:00', false, SiteOfferStatus::Ended],
]);

it('ne publie ni offre terminée, ni texte provisoire, ni dates inversées', function () {
    $this->travelTo(CarbonImmutable::parse('2027-01-15 12:00'));
    openSite();
    $save = app(SaveSiteOffer::class);

    $draft = $save->handle(null, offerData(), $this->superAdmin);
    expect(app(PublicSite::class)->offers(CarbonImmutable::today()))->toBe([]);

    $ended = $save->handle(null, offerData(['starts_on' => '2027-01-01', 'ends_on' => '2027-01-14']), $this->superAdmin);
    expect(fn () => $save->setPublished($ended, true, $this->superAdmin))->toThrow(SiteException::class, 'date de fin est passée');

    $provisional = $save->handle(null, offerData(['text' => 'Texte [à remplacer]']), $this->superAdmin);
    expect(fn () => $save->setPublished($provisional, true, $this->superAdmin))->toThrow(SiteException::class);

    $live = $save->setPublished($draft, true, $this->superAdmin);
    expect(fn () => $save->handle($live, offerData(['text' => '[À remplacer]']), $this->superAdmin))->toThrow(SiteException::class)
        ->and(fn () => $save->handle(null, offerData(['ends_on' => '2027-01-09']), $this->superAdmin))->toThrow(ValidationException::class)
        ->and(app(PublicSite::class)->offers(CarbonImmutable::today())[0]->text)->toBe('Du vendredi au lundi.');
});

// --- Images -----------------------------------------------------------------------------

it('contrôle l\'image sur son contenu réel et son dossier', function () {
    $disk = Storage::disk(PublicFiles::DISK);
    $disk->put(PublicFiles::SITE_DIRECTORY.'/faux.png', '<?php echo 1;');
    UploadedFile::fake()->image('cin.png')->storeAs('customers', 'cin.png', PublicFiles::DISK);
    $disk->assertExists('customers/cin.png');

    foreach ([PublicFiles::SITE_DIRECTORY.'/faux.png', 'customers/cin.png', PublicFiles::SITE_DIRECTORY.'/../../customers/cin.png', PublicFiles::SITE_DIRECTORY.'/absente.png'] as $path) {
        expect(fn () => app(SaveSitePage::class)->handle(sitePage(SitePageKey::Services), pageData(['blocks' => [['title' => 'A', 'text' => 'B', 'image' => $path]]]), $this->superAdmin))
            ->toThrow(ValidationException::class)
            ->and(fn () => app(SaveSiteOffer::class)->handle(null, offerData(['image_path' => $path]), $this->superAdmin))
            ->toThrow(ValidationException::class);
    }
});

it('ne sert au public que l\'image d\'un contenu publié, et celle du brouillon au super admin', function () {
    $image = storedSiteImage();
    $blocks = [['title' => 'A', 'text' => 'B', 'image' => $image]];
    $page = app(SaveSitePage::class)->handle(sitePage(SitePageKey::Services), pageData(['blocks' => $blocks]), $this->superAdmin);
    $image = $page->draft['blocks'][0]['image']; // redessinée sous un autre nom (lot S7)

    $this->get(route('public-files.show', ['path' => $image]))->assertNotFound();
    $this->get(route('filament.admin.site.preview.image', ['path' => $image]))->assertRedirect();
    $this->actingAs($this->superAdmin)->get(route('filament.admin.site.preview.image', ['path' => $image]))->assertOk()->assertHeader('Content-Type', 'image/webp');

    app(PublishSitePage::class)->publish($page, $this->superAdmin);
    $this->get(route('public-files.show', ['path' => $image]))->assertOk();
});

it('retire l\'image d\'une offre avec la fin de l\'offre', function () {
    $this->travelTo(CarbonImmutable::parse('2027-01-15 12:00'));
    $image = storedSiteImage();
    $offer = app(SaveSiteOffer::class)->handle(null, offerData(['image_path' => $image]), $this->superAdmin);
    $image = (string) $offer->image_path;
    app(SaveSiteOffer::class)->setPublished($offer, true, $this->superAdmin);
    $this->get(route('public-files.show', ['path' => $image]))->assertOk();

    $this->travelTo(CarbonImmutable::parse('2027-01-21 08:00'));
    $this->get(route('public-files.show', ['path' => $image]))->assertNotFound();
});

it('efface une image seulement quand plus rien ne l\'utilise', function () {
    $image = storedSiteImage();
    $with = pageData(['blocks' => [['title' => 'A', 'text' => 'B', 'image' => $image]]]);
    $page = app(SaveSitePage::class)->handle(sitePage(SitePageKey::Services), $with, $this->superAdmin);
    $image = $page->draft['blocks'][0]['image'];
    $page = app(PublishSitePage::class)->publish($page, $this->superAdmin);

    $page = app(SaveSitePage::class)->handle($page, pageData(), $this->superAdmin);
    Storage::disk(PublicFiles::DISK)->assertExists($image); // encore en ligne

    app(PublishSitePage::class)->publish($page, $this->superAdmin);
    Storage::disk(PublicFiles::DISK)->assertMissing($image);
});

// --- Écrans du super admin --------------------------------------------------------------

it('modifie puis publie une page depuis le back-office, image comprise', function () {
    openSite();
    $this->actingAs($this->superAdmin);
    $page = sitePage(SitePageKey::Services);

    Livewire::test(ListSitePages::class)->assertOk()->assertSee('Questions fréquentes')->assertSee('Non publiée');

    $component = Livewire::test(EditSitePage::class, ['record' => $page->id])
        ->assertSchemaStateSet(['title' => 'Nos services'])
        ->fillForm(['title' => 'Services Aviator', 'intro' => null, 'blocks' => [
            ['title' => 'Entreprises', 'text' => 'Factures mensuelles.', 'image' => [UploadedFile::fake()->image('parc.png', 80, 50)]],
        ]])
        ->call('save')
        ->assertHasNoFormErrors();
    expect(app(PublicSite::class)->page(SitePageKey::Services))->toBeNull()
        ->and($page->fresh()->draft['title'])->toBe('Services Aviator');

    // « Publier » emporte la saisie en cours, pas seulement le dernier brouillon.
    $component->fillForm(['title' => 'Services en ligne'])->callAction('publish')->assertNotified('Page publiée.');

    $public = app(PublicSite::class)->page(SitePageKey::Services);
    expect($public?->title)->toBe('Services en ligne')
        ->and($public->blocks[0]['image'])->toStartWith(PublicFiles::SITE_DIRECTORY.'/');
    $this->get(route('public-files.show', ['path' => $public->blocks[0]['image']]))->assertOk();

    $component->callAction('withdraw')->assertNotified('Page retirée du site.');
    expect(app(PublicSite::class)->page(SitePageKey::Services))->toBeNull();
});

it('ne publie rien depuis l\'écran si la saisie est incomplète ou provisoire', function () {
    openSite();
    $this->actingAs($this->superAdmin);
    $page = sitePage(SitePageKey::Faq);

    Livewire::test(EditSitePage::class, ['record' => $page->id])
        ->callAction('publish')->assertNotified();
    Livewire::test(EditSitePage::class, ['record' => $page->id])
        ->fillForm(['title' => ''])->callAction('publish')->assertHasErrors(['data.title']);

    expect(app(PublicSite::class)->page(SitePageKey::Faq))->toBeNull();
});

it('crée, publie puis retire une offre depuis le back-office', function () {
    $this->travelTo(CarbonImmutable::parse('2027-01-15 12:00'));
    openSite();
    $this->actingAs($this->superAdmin);

    Livewire::test(ManageSiteOffers::class)->callAction('create', offerData())->assertHasNoFormErrors();
    $offer = SiteOffer::query()->sole();
    expect($offer->is_published)->toBeFalse();

    $toggle = TestAction::make('togglePublished')->table($offer);
    Livewire::test(ManageSiteOffers::class)->callAction($toggle)->assertSee('En ligne');
    expect(app(PublicSite::class)->offers(CarbonImmutable::today()))->toHaveCount(1);

    Livewire::test(ManageSiteOffers::class)->callAction($toggle);
    expect(app(PublicSite::class)->offers(CarbonImmutable::today()))->toBe([]);
});

it('montre l\'aperçu du brouillon au super admin, sans interpréter de HTML', function () {
    $this->actingAs($this->superAdmin);
    $page = app(SaveSitePage::class)->handle(sitePage(SitePageKey::About), pageData(['title' => 'À propos', 'blocks' => [['title' => '<b>gras</b>', 'text' => '<script>alert(1)</script>']]]), $this->superAdmin);

    $this->get(route('filament.admin.site.preview.page', ['page' => $page->id]))->assertOk()
        ->assertSee('Aperçu du brouillon enregistré')
        ->assertSee('&lt;b&gt;gras&lt;/b&gt;', false)
        ->assertDontSee('<script>alert(1)</script>', false);

    $offer = app(SaveSiteOffer::class)->handle(null, offerData(), $this->superAdmin);
    $this->get(route('filament.admin.site.preview.offer', ['offer' => $offer->id]))->assertOk()
        ->assertSee('Week-end')->assertSee('Jusqu\'au 20/01/2027');
});

// --- Ouverture séparée (D126) -------------------------------------------------------------

it('ferme le site par défaut', function () {
    expect(app(OnlineSettings::class)->site_enabled)->toBeFalse();
    $this->get(siteUrl())->assertNotFound();
});

it('sert, espace client fermé, les seules pages du site : ni compte, ni recherche, ni réservation', function () {
    openSite();
    // « Nos véhicules » et « Tarifs » (lots R3, R4) : pages du site, ouvertes elles aussi (revue R7).
    $open = ['', 'vehicules-de-location', 'tarifs', 'agences', 'conditions', 'confidentialite', 'contact'];

    foreach ($open as $path) {
        $this->get(siteUrl($path))->assertOk()->assertDontSee('Se connecter')->assertDontSee(route('client.login'), false);
    }

    // Toutes les autres routes de l'espace client, lues dans la table des routes.
    $checked = 0;
    foreach (Route::getRoutes()->getRoutes() as $route) {
        if ($route->getDomain() !== config('aviator.client.domain') || in_array(trim($route->uri(), '/'), $open, true)) {
            continue;
        }
        $method = $route->methods()[0];
        $uri = siteUrl((string) preg_replace('/\{[^}]+\}/', '1', $route->uri()));
        expect($this->call($method, $uri)->getStatusCode())->toBe(404, "{$method} {$uri}");
        $checked++;
    }
    expect($checked)->toBeGreaterThan(40);
});

it('propose le téléphone de l\'agence au lieu de la recherche quand l\'espace client est fermé', function () {
    Agency::factory()->create(['code' => 'SFX', 'name' => 'Sfax', 'city' => 'Sfax', 'phone' => '74 111 222']);
    openSite();

    $this->get(siteUrl('?agence=SOU'))->assertOk()
        ->assertSee('href="tel:73225410"', false)
        ->assertSee(route('client.home', ['agence' => 'SFX']), false)
        ->assertDontSee('Voir les véhicules disponibles')
        ->assertDontSee('réservée en 2 minutes');

    openSite(site: true, area: true);
    $this->get(siteUrl())->assertOk()->assertSee('Voir les véhicules disponibles')->assertSee('Se connecter');
});

it('n\'affiche pas le compte d\'un client encore connecté quand l\'espace client ferme', function () {
    openSite();
    $account = CustomerAccount::factory()->create(['email_verified_at' => now(), 'name' => 'Nour Trabelsi']);

    $this->actingAs($account, 'customer')->get(siteUrl('contact'))->assertOk()
        ->assertDontSee('Nour Trabelsi')
        ->assertDontSee('Écrire un message');
});
