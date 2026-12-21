<?php

use App\Domain\CustomerPortal\Catalogue\PublicCatalogue;
use App\Domain\Setup\Actions\SaveRatePlan;
use App\Domain\Setup\Actions\SaveSeason;
use App\Domain\Site\Actions\PublishSitePage;
use App\Domain\Site\Actions\SaveSiteOffer;
use App\Domain\Site\Actions\SaveSitePage;
use App\Domain\Site\SiteException;
use App\Enums\SitePageKey;
use App\Models\Agency;
use App\Models\CustomerAccount;
use App\Models\SiteOffer;
use App\Models\SitePage;
use App\Models\Vehicle;
use App\Models\VehicleCategory;
use App\Settings\OnlineSettings;
use App\Support\Authorization\Role;
use App\Support\Files\PublicFiles;
use App\Support\Ui\Format;
use Carbon\CarbonImmutable;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;

/*
 * Site public (avenant D122), lot S2 : accueil de présentation. Atouts, offres du moment,
 * agences et création de compte sous la recherche ; une section vide est absente ; les prix
 * sont ceux du catalogue, une offre n'en change aucun (D124).
 * Refonte, lot R2 (D132, D135) : accueil pleine largeur avec engagements, chiffres clés,
 * services et extrait de la foire aux questions ; la source interne n'est jamais affichée.
 */

uses(RefreshDatabase::class);

beforeEach(function () {
    Filament::setCurrentPanel(Filament::getPanel('admin'));
    Storage::fake(PublicFiles::DISK);
    $this->travelTo(CarbonImmutable::parse('2027-03-01 08:00'));
    $this->superAdmin = withTwoFactor(userWithProfile(Role::SuperAdmin));
    $this->sousse = Agency::factory()->create(['code' => 'SOU', 'name' => 'Sousse', 'city' => 'Sousse', 'phone' => '73 225 410']);
    homeSettings();
});

function homeSettings(bool $site = true, bool $area = true, bool $texts = true): void
{
    $settings = app(OnlineSettings::class);
    $settings->site_enabled = $site;
    $settings->enabled = $area;
    $settings->terms_text = 'Conditions.';
    $settings->privacy_text = 'Confidentialité.';
    $settings->public_texts_published = $texts;
    $settings->save();
}

function homeUrl(string $query = ''): string
{
    return 'http://'.config('aviator.client.domain').'/'.$query;
}

function publishHighlights(array $blocks): void
{
    $page = SitePage::query()->where('key', SitePageKey::Home->value)->sole();
    $page = app(SaveSitePage::class)->handle($page, ['title' => 'Pourquoi Aviator', 'blocks' => $blocks], test()->superAdmin);
    app(PublishSitePage::class)->publish($page, test()->superAdmin);
}

function publishHomePage(SitePageKey $key, string $title, array $blocks): void
{
    $page = SitePage::query()->where('key', $key->value)->sole();
    $page = app(SaveSitePage::class)->handle($page, ['title' => $title, 'blocks' => $blocks], test()->superAdmin);
    app(PublishSitePage::class)->publish($page, test()->superAdmin);
}

function publishOffer(array $overrides = []): void
{
    $save = app(SaveSiteOffer::class);
    $save->setPublished($save->handle(null, array_merge([
        'title' => 'Offre de mars', 'text' => 'Une semaine à petit prix.', 'starts_on' => '2027-03-01', 'ends_on' => '2027-03-10',
    ], $overrides), test()->superAdmin), true, test()->superAdmin);
}

function pricedCategory(Agency $agency, string $amount): void
{
    $admin = test()->superAdmin;
    $category = VehicleCategory::factory()->create(['code' => 'CIT', 'name' => 'Citadine', 'is_active' => true]);
    $season = app(SaveSeason::class)->handle(null, ['name' => 'Année 2027', 'starts_on' => '2027-01-01', 'ends_on' => '2027-12-31'], $admin);
    app(SaveRatePlan::class)->handle(null, [
        'vehicle_category_id' => $category->id, 'season_id' => $season->id, 'agency_id' => null,
        'valid_from' => '2027-01-01', 'valid_to' => null, 'is_active' => true,
        'lines' => [['min_days' => 1, 'max_days' => null, 'daily_amount' => $amount]],
    ], $admin);
    Vehicle::factory()->create(['vehicle_category_id' => $category->id, 'agency_id' => $agency->id]);
}

it('affiche les sections dans l\'ordre du plan, avec les contenus publiés', function () {
    publishHighlights([['title' => 'Quatre agences', 'text' => 'Du nord au sud.'], ['title' => 'Assistance', 'text' => '<i>Toujours</i> joignable.']]);
    publishOffer();
    pricedCategory($this->sousse, '95,500');

    $this->get(homeUrl())->assertOk()
        ->assertSeeInOrder(['Voir les véhicules disponibles', 'Nos catégories à Sousse', 'Offres du moment', 'Offre de mars', 'Jusqu\'au 10/03/2027', 'Pourquoi Aviator', 'Quatre agences', 'Assistance', 'Votre voiture en quatre étapes', 'Nos agences', 'Agence de Sousse', 'Créez votre compte', 'Prêt à partir ?'])
        ->assertSee('&lt;i&gt;Toujours&lt;/i&gt; joignable.', false);
});

it('n\'affiche aucune section vide', function () {
    $this->get(homeUrl())->assertOk()
        ->assertDontSee('id="atouts"', false)
        ->assertDontSee('id="offres"', false)
        ->assertDontSee('[À remplacer]');

    $this->sousse->update(['is_active' => false]);
    $this->get(homeUrl())->assertOk()->assertDontSee('id="agences"', false);
});

it('garde l\'accueil de l\'espace client quand le site public est fermé', function () {
    publishHighlights([['title' => 'Quatre agences', 'text' => 'Du nord au sud.']]);
    publishOffer();
    homeSettings(site: false);

    $this->get(homeUrl())->assertOk()->assertSee('Voir les véhicules disponibles');

    foreach (['atouts', 'offres', 'agences', 'compte'] as $section) {
        $this->get(homeUrl())->assertDontSee('id="'.$section.'"', false);
    }
});

it('affiche les mêmes prix que le catalogue, avec ou sans offre en ligne', function () {
    pricedCategory($this->sousse, '95,500');
    $catalogue = app(PublicCatalogue::class);
    $price = $catalogue->categoriesAt($catalogue->agency('SOU'), CarbonImmutable::today())[0]->fromDailyAmount;
    expect($price->toDecimalString())->toBe('95.500');

    $prices = function (): array {
        preg_match_all('/\d[\d \x{00A0}\x{202F}]*,\d{3}[ \x{00A0}\x{202F}]DT/u', (string) $this->get(homeUrl())->getContent(), $found);

        return $found[0];
    };

    $before = $prices();
    expect($before)->toBe([Format::money($price)]);

    publishOffer(['text' => 'Remise sur la citadine.']);
    expect($prices())->toBe($before);
});

it('retire l\'offre et son image le lendemain de la fin', function () {
    $image = UploadedFile::fake()->image('offre.jpg', 64, 40)->store(PublicFiles::SITE_DIRECTORY, PublicFiles::DISK);
    publishOffer(['image_path' => $image]);
    $image = (string) SiteOffer::query()->sole()->image_path;

    $this->get(homeUrl())->assertSee('Offre de mars')->assertSee(basename($image), false);

    $this->travelTo(CarbonImmutable::parse('2027-03-11 00:00'));
    $this->get(homeUrl())->assertOk()->assertDontSee('Offre de mars')->assertDontSee(basename($image), false);
});

it('invite à créer un compte seulement quand l\'inscription est possible', function () {
    $this->get(homeUrl())->assertSee('Créez votre compte');

    homeSettings(texts: false);
    $this->get(homeUrl())->assertOk()->assertDontSee('Créez votre compte');

    homeSettings(area: false);
    $this->get(homeUrl())->assertOk()->assertDontSee('Créez votre compte')->assertDontSee(route('client.register'), false);

    homeSettings();
    $account = CustomerAccount::factory()->create(['email_verified_at' => now()]);
    $this->actingAs($account, 'customer')->get(homeUrl())->assertOk()->assertDontSee('Créez votre compte');
});

it('garde un nombre de requêtes fixe quand les contenus augmentent', function () {
    $count = function (): int {
        DB::flushQueryLog();
        DB::enableQueryLog();
        $this->get(homeUrl())->assertOk();
        DB::disableQueryLog();

        return count(DB::getQueryLog());
    };

    publishHighlights([['title' => 'A', 'text' => 'Un.']]);
    publishOffer();
    $count();
    $before = $count();

    publishHighlights(array_fill(0, 6, ['title' => 'A', 'text' => 'Un.']));
    foreach (range(1, 4) as $i) {
        publishOffer(['title' => "Offre {$i}"]);
        Agency::factory()->create(['code' => "AG{$i}", 'name' => "Agence {$i}", 'city' => "Ville {$i}"]);
    }

    expect($count())->toBe($before);
});

it('affiche engagements et chiffres clés publiés, jamais leur source interne (D135)', function () {
    $this->get(homeUrl())->assertOk()->assertDontSee('id="engagements"', false)->assertDontSee('id="chiffres"', false);

    publishHomePage(SitePageKey::Guarantees, 'Nos engagements', [['title' => 'Paiement à l\'agence', 'text' => 'Aucune carte en ligne.', 'source' => 'Note interne SRC-ENG']]);
    publishHomePage(SitePageKey::Figures, 'Aviator en chiffres', [['title' => '12 ans', 'text' => 'd\'expérience', 'source' => 'Registre SRC-FIG']]);

    $this->get(homeUrl())->assertOk()
        ->assertSeeInOrder(['Voir les véhicules disponibles', 'Paiement à l', 'Aucune carte en ligne.', 'expérience', '12 ans', 'Nos catégories à Sousse'])
        ->assertDontSee('SRC-ENG')->assertDontSee('SRC-FIG');
});

it('exige une source interne pour chaque engagement et chaque chiffre', function (SitePageKey $key) {
    $page = SitePage::query()->where('key', $key->value)->sole();

    expect(fn () => app(SaveSitePage::class)->handle($page, ['title' => 'Titre', 'blocks' => [['title' => '4', 'text' => 'agences', 'source' => '']]], $this->superAdmin))
        ->toThrow(ValidationException::class, 'source interne');
    expect(fn () => app(PublishSitePage::class)->publish($page, $this->superAdmin))->toThrow(SiteException::class, '[À remplacer]');
})->with([SitePageKey::Guarantees, SitePageKey::Figures]);

it('limite le chiffre affiché à vingt caractères', function () {
    $page = SitePage::query()->where('key', SitePageKey::Figures->value)->sole();

    expect(fn () => app(SaveSitePage::class)->handle($page, ['title' => 'Titre', 'blocks' => [['title' => str_repeat('9', 21), 'text' => 'agences', 'source' => 'Registre']]], $this->superAdmin))
        ->toThrow(ValidationException::class);
});

it('reprend cinq questions de la foire aux questions et les services publiés, avec un lien vers leur page', function () {
    publishHomePage(SitePageKey::Faq, 'Questions fréquentes', array_map(fn (int $i): array => ['title' => "Question {$i} ?", 'text' => "Réponse {$i}."], range(1, 7)));
    publishHomePage(SitePageKey::Services, 'Nos services', [['title' => 'Transferts', 'text' => "Aéroport et hôtel.\nDétail réservé à la page."]]);

    $this->get(homeUrl())->assertOk()
        ->assertSeeInOrder([route('client.services'), 'Tous nos services', 'Transferts', 'Aéroport et hôtel.', route('client.faq'), 'Toutes les questions', 'Question 1', 'Question 5'])
        ->assertDontSee('Question 6')->assertDontSee('Détail réservé à la page.');
});
