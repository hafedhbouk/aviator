<?php

use App\Domain\CustomerPortal\Catalogue\CatalogueFilter;
use App\Domain\Setup\Actions\SaveRatePlan;
use App\Domain\Setup\Actions\SaveSeason;
use App\Domain\Setup\Actions\SaveVehicleCategory;
use App\Enums\FuelType;
use App\Enums\Transmission;
use App\Enums\VehicleStatus;
use App\Models\Agency;
use App\Models\Vehicle;
use App\Models\VehicleCategory;
use App\Settings\OnlineSettings;
use App\Support\Authorization\Role;
use App\Support\Files\PublicFiles;
use Carbon\CarbonImmutable;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;

/*
 * Refonte du site public, lot R3 (D133) : caractéristiques et galerie de modèles des catégories,
 * page « Nos véhicules » filtrée et triée côté serveur, page d'une catégorie refaite.
 */

uses(RefreshDatabase::class);

beforeEach(function () {
    Filament::setCurrentPanel(Filament::getPanel('admin'));
    Storage::fake(PublicFiles::DISK);
    $this->travelTo(CarbonImmutable::parse('2027-03-01 08:00'));
    $this->admin = withTwoFactor(userWithProfile(Role::SuperAdmin));
    $this->season = app(SaveSeason::class)->handle(null, ['name' => 'Année 2027', 'starts_on' => '2027-01-01', 'ends_on' => '2027-12-31'], $this->admin);
    $this->sousse = Agency::factory()->create(['code' => 'SOU', 'name' => 'Sousse', 'city' => 'Sousse', 'phone' => '73 225 410']);
    $settings = app(OnlineSettings::class);
    $settings->site_enabled = true;
    $settings->enabled = true;
    $settings->save();
});

function fleetUrl(string $path): string
{
    return 'http://'.config('aviator.client.domain').'/'.$path;
}

function fleetPhoto(string $name = 'modele.png'): string
{
    return UploadedFile::fake()->image($name, 320, 200)->store(PublicFiles::CATEGORY_DIRECTORY, PublicFiles::DISK);
}

/**
 * Catégorie présentée à Sousse, avec son prix journalier et ses caractéristiques.
 *
 * @param  array<string, mixed>  $features
 */
function fleetCategory(string $code, string $name, string $amount, array $features = [], int $order = 0): VehicleCategory
{
    $category = app(SaveVehicleCategory::class)->handle(null, ['code' => $code, 'name' => $name, 'sort_order' => $order, ...$features], test()->admin);
    app(SaveRatePlan::class)->handle(null, [
        'vehicle_category_id' => $category->id, 'season_id' => test()->season->id, 'agency_id' => null,
        'valid_from' => '2027-01-01', 'valid_to' => null, 'is_active' => true,
        'lines' => [['min_days' => 1, 'max_days' => null, 'daily_amount' => $amount]],
    ], test()->admin);
    $vehicle = Vehicle::factory()->create(['vehicle_category_id' => $category->id, 'agency_id' => test()->sousse->id]);
    $vehicle->forceFill(['status' => VehicleStatus::Available, 'current_agency_id' => test()->sousse->id])->saveQuietly();

    return $category;
}

/**
 * Noms des catégories de la liste, dans l'ordre affiché.
 *
 * @return list<string>
 */
function fleetListed(string $html): array
{
    $start = strpos($html, 'id="liste"');
    $end = strpos($html, 'Besoin d');
    preg_match_all('/after:inset-0 hover:underline">([^<]+)</', substr($html, (int) $start, (int) $end - (int) $start), $found);

    return $found[1];
}

// --- Caractéristiques et galerie (D133) -----------------------------------------------

it('enregistre les caractéristiques et une galerie de modèles redessinée, puis efface la photo retirée', function () {
    $first = fleetPhoto('clio.png');
    $second = fleetPhoto('208.jpg');

    $category = app(SaveVehicleCategory::class)->handle(null, [
        'code' => 'CIT', 'name' => 'Citadine', 'seats' => '5', 'luggage' => '2', 'doors' => '5',
        'transmission' => 'manual', 'fuel_type' => 'petrol', 'air_conditioning' => '1', 'public_badge' => 'La plus demandée',
        'gallery' => [['path' => $first, 'model' => 'Renault Clio'], ['path' => [$second], 'model' => 'Peugeot 208']],
    ], $this->admin);

    expect($category->seats)->toBe(5)->and($category->luggage)->toBe(2)->and($category->doors)->toBe(5)
        ->and($category->transmission)->toBe(Transmission::Manual)->and($category->fuel_type)->toBe(FuelType::Petrol)
        ->and($category->air_conditioning)->toBeTrue()->and($category->public_badge)->toBe('La plus demandée')
        ->and(array_column($category->gallery, 'model'))->toBe(['Renault Clio', 'Peugeot 208']);

    [$clio, $peugeot] = array_column($category->gallery, 'path');
    expect($clio)->toEndWith('.webp')->and($peugeot)->toEndWith('.webp');
    Storage::disk(PublicFiles::DISK)->assertMissing($first);
    Storage::disk(PublicFiles::DISK)->assertMissing($second);

    // Photo de la galerie servie au public ; retirée, elle est effacée et n'est plus servie.
    $this->get(fleetUrl('fichiers/public/'.$peugeot))->assertOk()->assertHeader('Content-Type', 'image/webp');

    app(SaveVehicleCategory::class)->handle($category, ['code' => 'CIT', 'name' => 'Citadine', 'gallery' => [['path' => $clio, 'model' => 'Renault Clio']]], $this->admin);

    expect($category->refresh()->gallery)->toBe([['path' => $clio, 'model' => 'Renault Clio']]);
    Storage::disk(PublicFiles::DISK)->assertMissing($peugeot);
    Storage::disk(PublicFiles::DISK)->assertExists($clio);
    $this->get(fleetUrl('fichiers/public/'.$peugeot))->assertNotFound();

    // Saisie sans ces champs (formulaire partiel) : caractéristiques et galerie inchangées.
    app(SaveVehicleCategory::class)->handle($category, ['code' => 'CIT', 'name' => 'Citadine'], $this->admin);
    expect($category->refresh()->seats)->toBe(5)->and($category->gallery)->toHaveCount(1);
});

it('refuse une caractéristique hors limites ou une galerie invalide', function (array $data) {
    expect(fn () => app(SaveVehicleCategory::class)->handle(null, ['code' => 'CIT', 'name' => 'Citadine', ...$data], $this->admin))
        ->toThrow(ValidationException::class);

    expect(VehicleCategory::query()->count())->toBe(0);
})->with([
    'places' => [['seats' => '0']],
    'portes' => [['doors' => '12']],
    'boîte inconnue' => [['transmission' => 'cvt']],
    'carburant inconnu' => [['fuel_type' => 'gpl']],
    'climatisation' => [['air_conditioning' => 'peut-être']],
    'mention trop longue' => [['public_badge' => str_repeat('a', 41)]],
    'photo sans modèle' => [fn () => ['gallery' => [['path' => fleetPhoto(), 'model' => '']]]],
    'photo absente du disque' => [['gallery' => [['path' => PublicFiles::CATEGORY_DIRECTORY.'/absente.png', 'model' => 'Clio']]]],
    'photo hors du répertoire' => [fn () => ['gallery' => [['path' => UploadedFile::fake()->image('a.png')->store(PublicFiles::COMPANY_DIRECTORY, PublicFiles::DISK), 'model' => 'Clio']]]],
    'sept photos' => [fn () => ['gallery' => array_map(fn (int $i): array => ['path' => fleetPhoto("m{$i}.png"), 'model' => "Modèle {$i}"], range(1, 7))]],
]);

// --- Nos véhicules ----------------------------------------------------------------------

it('présente les catégories de l\'agence avec leurs caractéristiques, triées par prix', function () {
    fleetCategory('SUV', 'SUV compact', '140', ['seats' => 5, 'luggage' => 3, 'transmission' => 'automatic', 'fuel_type' => 'petrol', 'air_conditioning' => '1'], 10);
    fleetCategory('CIT', 'Citadine', '95', ['seats' => 5, 'luggage' => 2, 'doors' => 5, 'transmission' => 'manual', 'fuel_type' => 'petrol', 'public_badge' => 'La plus demandée'], 20);

    $html = $this->get(fleetUrl('vehicules-de-location'))->assertOk()
        ->assertSee('Nos véhicules de location')->assertSee('2 catégories')
        ->assertSeeInOrder(['La plus demandée', 'Citadine', '5 places', '2 valises', '5 portes', 'Manuelle', 'Essence', 'SUV compact', '3 valises', 'Automatique', 'Clim.'])
        ->getContent();

    expect(fleetListed($html))->toBe(['Citadine', 'SUV compact']);
    expect(fleetListed((string) $this->get(fleetUrl('vehicules-de-location?tri=prix-desc'))->getContent()))->toBe(['SUV compact', 'Citadine']);
    expect(fleetListed((string) $this->get(fleetUrl('vehicules-de-location?tri=ordre'))->getContent()))->toBe(['SUV compact', 'Citadine']);
});

it('filtre côté serveur, n\'admet dans un filtre que les valeurs saisies et ignore les valeurs inconnues', function () {
    fleetCategory('ECO', 'Économique', '75', ['seats' => 4, 'transmission' => 'manual', 'fuel_type' => 'petrol']);
    fleetCategory('SUV', 'SUV compact', '140', ['seats' => 5, 'transmission' => 'automatic', 'fuel_type' => 'diesel']);
    fleetCategory('VAN', 'Monospace', '190', ['seats' => 8, 'transmission' => 'manual', 'fuel_type' => 'diesel']);
    fleetCategory('LUX', 'Premium', '220');

    $listed = fn (string $query): array => fleetListed((string) $this->get(fleetUrl('vehicules-de-location?'.$query))->assertOk()->getContent());

    expect($listed(''))->toBe(['Économique', 'SUV compact', 'Monospace', 'Premium'])
        ->and($listed('boite[]=automatic'))->toBe(['SUV compact'])
        ->and($listed('boite[]=automatic&boite[]=manual'))->toBe(['Économique', 'SUV compact', 'Monospace'])
        ->and($listed('places[]=grand'))->toBe(['Monospace'])
        ->and($listed('places[]=petit&carburant[]=diesel'))->toBe(['SUV compact'])
        ->and($listed('type[]=lux&type[]=eco'))->toBe(['Économique', 'Premium'])
        ->and($listed('boite[]=cvt&places=enorme&carburant[]=gpl&tri=hasard&type[]=../x&type[][x]=1'))->toBe(['Économique', 'SUV compact', 'Monospace', 'Premium']);

    $this->get(fleetUrl('vehicules-de-location?boite[]=automatic&carburant[]=petrol'))->assertOk()
        ->assertSee('Aucune catégorie ne correspond à ces filtres.')
        ->assertSee('href="'.e(route('client.vehicles', ['agence' => 'SOU', 'boite' => ['automatic']])).'"', false);
});

it('ne propose en filtre que les valeurs présentes dans l\'agence', function () {
    fleetCategory('CIT', 'Citadine', '95', ['seats' => 5, 'transmission' => 'manual', 'fuel_type' => 'petrol']);

    $this->get(fleetUrl('vehicules-de-location'))->assertOk()
        ->assertSee('value="manual"', false)->assertDontSee('value="automatic"', false)
        ->assertSee('value="petrol"', false)->assertDontSee('value="hybrid"', false)
        ->assertSee('value="petit"', false)->assertDontSee('value="grand"', false);
});

it('garde un nombre de requêtes fixe quand les catégories augmentent', function () {
    $count = function (): int {
        DB::flushQueryLog();
        DB::enableQueryLog();
        $this->get(fleetUrl('vehicules-de-location?boite[]=manual'))->assertOk();
        DB::disableQueryLog();

        return count(DB::getQueryLog());
    };

    fleetCategory('CIT', 'Citadine', '95', ['transmission' => 'manual']);
    $count();
    $before = $count();

    foreach (range(1, 4) as $i) {
        fleetCategory("CA{$i}", "Catégorie {$i}", (string) (100 + $i), ['transmission' => 'manual', 'gallery' => [['path' => fleetPhoto("c{$i}.png"), 'model' => "Modèle {$i}"]]]);
    }

    expect($count())->toBe($before);
});

it('reste introuvable site fermé', function () {
    fleetCategory('CIT', 'Citadine', '95');
    $settings = app(OnlineSettings::class);
    $settings->site_enabled = false;
    $settings->save();

    $this->get(fleetUrl('vehicules-de-location'))->assertNotFound();
});

it('lit les filtres de l\'adresse sans jamais échouer', function () {
    $filter = CatalogueFilter::fromQuery(['type' => 'cit', 'boite' => ['manual', 'manual', 7], 'places' => ['grand', 'x'], 'carburant' => ['hybrid'], 'tri' => 'prix-desc']);

    expect($filter->types)->toBe(['CIT'])->and($filter->transmissions)->toBe([Transmission::Manual])
        ->and($filter->seats)->toBe(['grand'])->and($filter->fuels)->toBe([FuelType::Hybrid])->and($filter->sort)->toBe('prix-desc')
        ->and($filter->queryWithout('boite', 'manual'))->toBe(['type' => ['CIT'], 'places' => ['grand'], 'carburant' => ['hybrid'], 'tri' => 'prix-desc']);
});

// --- Page d'une catégorie -------------------------------------------------------------

it('présente la galerie, les caractéristiques et les catégories proches', function () {
    fleetCategory('ECO', 'Économique', '75', [], 10);
    $category = fleetCategory('CIT', 'Citadine', '95', [
        'seats' => 5, 'luggage' => 2, 'air_conditioning' => '0',
        'gallery' => [['path' => fleetPhoto('clio.png'), 'model' => 'Renault Clio'], ['path' => fleetPhoto('208.png'), 'model' => 'Peugeot 208']],
    ], 20);
    fleetCategory('BER', 'Berline', '110', [], 30);
    fleetCategory('SUV', 'SUV compact', '140', [], 40);
    fleetCategory('LUX', 'Premium', '220', [], 50);
    [$clio, $peugeot] = array_column($category->refresh()->gallery, 'path');

    $html = $this->get(fleetUrl('categories/CIT'))->assertOk()
        ->assertSee('src="/fichiers/public/'.$clio.'"', false)
        ->assertSee('aria-label="Voir Peugeot 208"', false)
        ->assertSeeInOrder(['Caractéristiques', '5 adultes', '2 grandes valises', 'Climatisation', 'Non'])
        ->assertSeeInOrder(['Catégories proches', 'Économique', 'Berline', 'SUV compact'])
        ->getContent();

    // Les trois voisines dans l'ordre du siège ; Premium, plus loin, n'est que dans le pied de page.
    $main = substr($html, (int) strpos($html, '<main'), (int) strpos($html, '</main>') - (int) strpos($html, '<main'));
    expect($main)->not->toContain('Premium');

    // ?photo=1 : le deuxième modèle en grand ; un numéro hors galerie est ignoré.
    $this->get(fleetUrl('categories/CIT?photo=1'))->assertOk()->assertSee('alt="Peugeot 208" class="h-full w-full object-contain">', false);
    $this->get(fleetUrl('categories/CIT?photo=9'))->assertOk()->assertSee('src="/fichiers/public/'.$clio.'"', false);
});

it('relie « Nos véhicules » au menu et à l\'accueil du site', function () {
    fleetCategory('CIT', 'Citadine', '95');

    $this->get(fleetUrl(''))->assertOk()
        ->assertSee('href="'.route('client.vehicles').'"', false)
        ->assertSee('Voir toute la flotte');
});
