<?php

use App\Domain\Setup\Actions\SaveRatePlan;
use App\Domain\Setup\Actions\SaveSeason;
use App\Domain\Site\Actions\PublishSitePage;
use App\Domain\Site\Actions\SaveSitePage;
use App\Enums\SitePageKey;
use App\Http\Client\SearchIndexing;
use App\Models\Agency;
use App\Models\AgencyLocation;
use App\Models\CustomerAccount;
use App\Models\SitePage;
use App\Models\Vehicle;
use App\Models\VehicleCategory;
use App\Settings\OnlineSettings;
use App\Support\Authorization\Role;
use Carbon\CarbonImmutable;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Route;

/*
 * Site public (avenant D122), lot S6 : référencement (D130). Rien n'est indexable par défaut, ni
 * en recette, ni site fermé ; jamais le compte, les devis, les résultats ou le back-office ; le
 * plan du site ne cite que des pages qui répondent.
 */

uses(RefreshDatabase::class);

beforeEach(function () {
    Filament::setCurrentPanel(Filament::getPanel('admin'));
    $this->travelTo(CarbonImmutable::parse('2027-03-01 08:00'));
    $this->superAdmin = withTwoFactor(userWithProfile(Role::SuperAdmin));
    $this->sousse = Agency::factory()->create(['code' => 'SOU', 'name' => 'Sousse', 'city' => 'Sousse', 'phone' => '73 225 410', 'address' => 'Boulevard </script><b>14</b>']);
    indexing();
});

function indexing(bool $indexable = true, bool $site = true, bool $area = true, bool $texts = false): void
{
    config(['aviator.client.indexable' => $indexable]);
    $settings = app(OnlineSettings::class);
    $settings->site_enabled = $site;
    $settings->enabled = $area;
    $settings->terms_text = 'Conditions.';
    $settings->privacy_text = 'Confidentialité.';
    $settings->public_texts_published = $texts;
    $settings->save();
}

function indexUrl(string $path = ''): string
{
    return 'http://'.config('aviator.client.domain').'/'.$path;
}

function indexedCategory(string $code, bool $priced = true): VehicleCategory
{
    $category = VehicleCategory::factory()->create(['code' => $code, 'name' => "Catégorie {$code}", 'is_active' => true]);
    Vehicle::factory()->create(['vehicle_category_id' => $category->id, 'agency_id' => test()->sousse->id]);

    if ($priced) {
        $season = app(SaveSeason::class)->handle(null, ['name' => "Année {$code}", 'starts_on' => '2027-01-01', 'ends_on' => '2027-12-31'], test()->superAdmin);
        app(SaveRatePlan::class)->handle(null, [
            'vehicle_category_id' => $category->id, 'season_id' => $season->id, 'agency_id' => null,
            'valid_from' => '2027-01-01', 'valid_to' => null, 'is_active' => true,
            'lines' => [['min_days' => 1, 'max_days' => null, 'daily_amount' => '95']],
        ], test()->superAdmin);
    }

    return $category;
}

/** @return list<string> */
function sitemapUrls(): array
{
    $xml = simplexml_load_string((string) test()->get(indexUrl('sitemap.xml'))->assertOk()->getContent());

    return array_map(fn ($url): string => (string) $url->loc, iterator_to_array($xml->url, false));
}

it('n\'indexe rien tant que l\'adresse n\'est pas déclarée indexable ou que le site est fermé', function (array $state) {
    indexing(...$state);

    $this->get(indexUrl())->assertHeader('X-Robots-Tag', 'noindex, nofollow');
    $this->get(indexUrl('sitemap.xml'))->assertNotFound();
    expect($this->get(indexUrl('robots.txt'))->assertOk()->getContent())->toBe("User-agent: *\nDisallow: /\n");
})->with([
    'recette, site ouvert' => [['indexable' => false]],
    'site fermé, espace client ouvert' => [['site' => false]],
    'tout fermé' => [['site' => false, 'area' => false]],
]);

it('n\'est pas indexable sans réglage explicite, même avec APP_ENV=production', function () {
    $config = require base_path('config/aviator.php');
    expect($config['client']['indexable'])->toBeFalse();

    $this->app->detectEnvironment(fn (): string => 'production');
    config(['aviator.client.indexable' => $config['client']['indexable']]);
    expect(app(SearchIndexing::class)->siteIsIndexable())->toBeFalse();
});

it('autorise les pages du site et interdit toutes les autres, connecté ou non', function () {
    $this->get(indexUrl())->assertOk()->assertHeaderMissing('X-Robots-Tag');
    $this->get(indexUrl('agences/SOU'))->assertOk()->assertHeaderMissing('X-Robots-Tag');
    $this->get(indexUrl('agences/XXX'))->assertNotFound()->assertHeader('X-Robots-Tag', 'noindex, nofollow');

    // Textes juridiques non publiés : la page « Bientôt disponible » n'est pas indexée.
    $this->get(indexUrl('conditions'))->assertOk()->assertHeader('X-Robots-Tag', 'noindex, nofollow');
    indexing(texts: true);
    $this->get(indexUrl('conditions'))->assertOk()->assertHeaderMissing('X-Robots-Tag');

    $account = CustomerAccount::factory()->create(['email_verified_at' => now()]);
    $checked = 0;

    foreach (Route::getRoutes()->getRoutes() as $route) {
        if ($route->getDomain() !== config('aviator.client.domain') || ! in_array('GET', $route->methods(), true)
            || in_array($route->getName(), SearchIndexing::PAGES, true)) {
            continue;
        }

        $url = indexUrl(trim((string) preg_replace('/\{[^}]+\}/', '1', $route->uri()), '/'));
        $this->get($url)->assertHeader('X-Robots-Tag', 'noindex, nofollow');
        $this->actingAs($account, 'customer')->get($url)->assertHeader('X-Robots-Tag', 'noindex, nofollow');
        auth('customer')->logout();
        $checked++;
    }

    expect($checked)->toBeGreaterThan(20);
    $this->get('http://localhost/admin/login')->assertOk()->assertHeader('X-Robots-Tag', 'noindex, nofollow');
});

it('donne des consignes propres à chaque domaine', function () {
    $robots = (string) $this->get(indexUrl('robots.txt'))->assertOk()->getContent();
    expect($robots)->toContain("Disallow: /devis\n")->toContain("Disallow: /vehicules\n")
        ->toContain('Sitemap: ')->toContain('/sitemap.xml')->not->toContain("Disallow: /\n");

    expect($this->get('http://localhost/robots.txt')->assertOk()->getContent())->toBe("User-agent: *\nDisallow: /\n")
        ->and(file_exists(public_path('robots.txt')))->toBeFalse();
});

it('liste au plan du site les seules pages publiques qui répondent', function () {
    indexedCategory('CIT');
    indexedCategory('SUV', priced: false);
    Agency::factory()->create(['code' => 'OFF', 'name' => 'Fermée', 'city' => 'Gabès', 'is_active' => false]);
    $page = SitePage::query()->where('key', SitePageKey::About->value)->sole();
    $page = app(SaveSitePage::class)->handle($page, ['title' => 'À propos', 'blocks' => [['title' => 'Aviator', 'text' => 'Texte.']]], $this->superAdmin);

    $paths = fn (): array => array_map(fn (string $url): string => ltrim((string) parse_url($url, PHP_URL_PATH), '/'), sitemapUrls());
    expect($paths())->toEqualCanonicalizing(['', 'vehicules-de-location', 'tarifs', 'agences', 'contact', 'agences/SOU', 'categories/CIT']);

    app(PublishSitePage::class)->publish($page, $this->superAdmin);
    indexing(texts: true);
    expect($paths())->toEqualCanonicalizing(['', 'vehicules-de-location', 'tarifs', 'agences', 'contact', 'agences/SOU', 'categories/CIT', 'a-propos', 'conditions', 'confidentialite']);

    foreach ($paths() as $path) {
        $this->get(indexUrl($path))->assertOk()->assertHeaderMissing('X-Robots-Tag');
    }
});

it('donne à chaque page du plan un titre et une description propres, et une adresse de référence sans paramètre', function () {
    indexedCategory('CIT');
    indexing(texts: true);
    $titles = [];

    foreach (sitemapUrls() as $url) {
        $html = (string) $this->get($url)->assertOk()->getContent();
        preg_match('/<title>([^<]+)<\/title>/', $html, $title);
        preg_match('/<link rel="canonical" href="([^"]+)">/', $html, $canonical);
        $titles[] = $title[1];
        expect(rtrim($canonical[1], '/'))->toBe(rtrim($url, '/'))
            ->and($html)->toContain('property="og:title"')->toContain('property="og:image"');

        if (! str_contains($url, 'conditions') && ! str_contains($url, 'confidentialite')) {
            expect($html)->toContain('<meta name="description"');
        }
    }

    expect(array_unique($titles))->toHaveCount(count($titles));

    // Même page sous une autre écriture : une seule adresse de référence.
    $this->get(indexUrl('agences/sou'))->assertOk()->assertSee('rel="canonical" href="'.indexUrl('agences/SOU').'"', false);
    $this->get(indexUrl('?agence=SOU'))->assertOk()->assertDontSee('rel="canonical" href="'.indexUrl('?agence=SOU'), false);
});

it('décrit l\'agence et ses horaires en données structurées, sans prix ni balise interprétée', function () {
    AgencyLocation::factory()->create([
        'agency_id' => $this->sousse->id, 'name' => 'Aéroport', 'address' => null, 'is_active' => true,
        'opening_hours' => ['monday' => [['open' => '08:00', 'close' => '18:00']]],
    ]);

    $html = (string) $this->get(indexUrl('agences/SOU'))->assertOk()->getContent();
    expect(preg_match('/<script type="application\/ld\+json">(.*?)<\/script>/s', $html, $found))->toBe(1);
    $data = json_decode($found[1], true, flags: JSON_THROW_ON_ERROR);

    expect($data['@type'])->toBe('AutoRental')
        ->and($data['telephone'])->toBe('73 225 410')
        ->and($data['address']['streetAddress'])->toBe('Boulevard </script><b>14</b>')
        ->and($data['location'][0]['openingHoursSpecification'][0])->toMatchArray(['dayOfWeek' => 'https://schema.org/Monday', 'opens' => '08:00', 'closes' => '18:00'])
        ->and($found[1])->not->toContain('<')->not->toContain('price');
});
