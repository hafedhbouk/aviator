<?php

use App\Domain\CustomerPortal\Catalogue\CatalogueAgency;
use App\Domain\CustomerPortal\Catalogue\PublicCatalogue;
use App\Domain\Pricing\StartingPrice;
use App\Domain\Setup\Actions\SaveRatePlan;
use App\Domain\Setup\Actions\SaveSeason;
use App\Domain\Setup\Actions\SaveVehicleCategory;
use App\Domain\Setup\Exceptions\SetupException;
use App\Enums\VehicleStatus;
use App\Models\Agency;
use App\Models\Season;
use App\Models\User;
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
 * Phase 11, lot L6 : catalogue public de l'espace client (L-06, D121). Catégories de
 * l'agence choisie, prix « à partir de » lus dans les grilles (RG-18), contenus saisis
 * sur la catégorie, photo servie depuis le disque privé (D21).
 */

uses(RefreshDatabase::class);

beforeEach(function () {
    Filament::setCurrentPanel(Filament::getPanel('admin'));
    CarbonImmutable::setTestNow('2027-03-01 08:00');

    $settings = app(OnlineSettings::class);
    $settings->enabled = true;
    $settings->save();

    $this->admin = withTwoFactor(userWithProfile(Role::Admin));
    $this->sousse = Agency::factory()->create(['code' => 'SOU', 'name' => 'Sousse', 'city' => 'Sousse']);
    $this->djerba = Agency::factory()->create(['code' => 'DJE', 'name' => 'Djerba', 'city' => 'Djerba']);
    $this->year = catalogueSeason($this->admin, 'Année 2027', '2027-01-01', '2027-12-31');
});

afterEach(fn () => CarbonImmutable::setTestNow());

function catalogueSeason(User $admin, string $name, string $from, string $to): Season
{
    return app(SaveSeason::class)->handle(null, ['name' => $name, 'starts_on' => $from, 'ends_on' => $to], $admin);
}

/**
 * @param  list<array{0: int, 1: int|null, 2: string}>  $lines  [min_days, max_days, prix journalier]
 */
function catalogueGrid(User $admin, VehicleCategory $category, Season $season, ?Agency $agency, array $lines, bool $active = true): void
{
    app(SaveRatePlan::class)->handle(null, [
        'vehicle_category_id' => $category->id, 'season_id' => $season->id, 'agency_id' => $agency?->id,
        'valid_from' => $season->starts_on->toDateString(), 'valid_to' => null, 'is_active' => $active,
        'lines' => array_map(fn (array $line): array => ['min_days' => $line[0], 'max_days' => $line[1], 'daily_amount' => $line[2]], $lines),
    ], $admin);
}

function catalogueCategory(string $code, string $name, array $attributes = []): VehicleCategory
{
    return VehicleCategory::factory()->create($attributes + ['code' => $code, 'name' => $name, 'is_active' => true]);
}

function catalogueVehicle(VehicleCategory $category, Agency $agency, VehicleStatus $status = VehicleStatus::Available): Vehicle
{
    $vehicle = Vehicle::factory()->create(['vehicle_category_id' => $category->id, 'agency_id' => $agency->id]);
    Vehicle::query()->withoutGlobalScopes()->whereKey($vehicle->id)->update(['status' => $status->value]);

    return $vehicle;
}

function clientHome(string $query = ''): string
{
    return 'http://'.config('aviator.client.domain').'/'.($query === '' ? '' : '?'.$query);
}

// --- Catégories présentées ---------------------------------------------------------

it('présente les catégories de l\'agence choisie avec leur prix « à partir de »', function () {
    $citadine = catalogueCategory('CIT', 'Citadine', ['example_models' => 'Renault Clio, Hyundai i10', 'equipment' => ['Climatisation', '5 places']]);
    catalogueGrid($this->admin, $citadine, $this->year, null, [[1, 6, '95,000'], [7, null, '85,500']]);
    catalogueVehicle($citadine, $this->sousse);

    $this->get(clientHome('agence=SOU'))
        ->assertOk()
        ->assertSee('Nos catégories à Sousse')
        ->assertSee('Citadine')
        ->assertSee('Renault Clio, Hyundai i10 ou similaire')
        ->assertSee('Climatisation · 5 places')
        ->assertSee('85,500 DT')
        ->assertSee('1 catégorie')
        ->assertSee('Prix indicatifs hors taxes en basse saison');
});

it('écarte les catégories inactives, sans véhicule dans l\'agence, sorties du parc ou sans grille', function () {
    $shown = catalogueCategory('CIT', 'Citadine');
    catalogueGrid($this->admin, $shown, $this->year, null, [[1, null, '95,000']]);
    catalogueVehicle($shown, $this->sousse);

    $inactive = catalogueCategory('BER', 'Berline');
    catalogueGrid($this->admin, $inactive, $this->year, null, [[1, null, '110,000']]);
    catalogueVehicle($inactive, $this->sousse);
    $inactive->update(['is_active' => false]);

    $elsewhere = catalogueCategory('SUV', 'SUV compact');
    catalogueGrid($this->admin, $elsewhere, $this->year, null, [[1, null, '160,000']]);
    catalogueVehicle($elsewhere, $this->djerba);

    $retired = catalogueCategory('VAN', 'Monospace');
    catalogueGrid($this->admin, $retired, $this->year, null, [[1, null, '200,000']]);
    catalogueVehicle($retired, $this->sousse, VehicleStatus::Retired);

    $unpriced = catalogueCategory('PRE', 'Premium');
    catalogueVehicle($unpriced, $this->sousse);

    $this->get(clientHome('agence=SOU'))
        ->assertOk()
        ->assertSee('Citadine')
        ->assertDontSee('Berline')
        ->assertDontSee('SUV compact')
        ->assertDontSee('Monospace')
        ->assertDontSee('Premium');

    $this->get(clientHome('agence=DJE'))->assertOk()->assertSee('SUV compact')->assertDontSee('Citadine');
});

it('garde une catégorie dont les véhicules sont loués ou en maintenance : elle reste au catalogue', function () {
    $category = catalogueCategory('CIT', 'Citadine');
    catalogueGrid($this->admin, $category, $this->year, null, [[1, null, '95,000']]);
    catalogueVehicle($category, $this->sousse, VehicleStatus::Maintenance);

    $this->get(clientHome('agence=SOU'))->assertOk()->assertSee('Citadine');
});

it('affiche un message quand l\'agence n\'a aucune catégorie présentable', function () {
    $this->get(clientHome('agence=SOU'))
        ->assertOk()
        ->assertSee('Aucune catégorie n\'est présentée pour l\'instant dans cette agence.')
        ->assertDontSee('Prix indicatifs');
});

// --- Choix de l'agence -------------------------------------------------------------

it('choisit l\'agence par son code, casse ignorée, et la première agence active sinon', function () {
    Agency::factory()->create(['code' => 'TUN', 'name' => 'Tunis', 'city' => 'Tunis', 'is_active' => false]);

    $this->get(clientHome('agence=sou'))->assertOk()->assertSee('Nos catégories à Sousse');
    $this->get(clientHome())->assertOk()->assertSee('Nos catégories à Djerba');
    $this->get(clientHome('agence=INCONNUE'))->assertOk()->assertSee('Nos catégories à Djerba');
    $this->get(clientHome('agence=TUN'))->assertOk()->assertSee('Nos catégories à Djerba');
    $this->get(clientHome('agence[]=SOU'))->assertOk()->assertSee('Nos catégories à Djerba');
});

it('propose les agences actives dans la carte de recherche et le pied de page', function () {
    Agency::factory()->create(['code' => 'TUN', 'name' => 'Tunis', 'city' => 'Tunis', 'is_active' => false]);

    $response = $this->get(clientHome('agence=SOU'))->assertOk();

    $response->assertSee('name="agence" value="DJE"', false)
        ->assertSee('name="agence" value="SOU"', false)
        ->assertDontSee('value="TUN"', false)
        ->assertSee('DJERBA · SOUSSE')
        ->assertSee('Aviator Rent Car · Djerba, Sousse');

    expect(substr_count($response->getContent(), 'checked'))->toBe(1);
});

it('répond 404 tant que l\'espace client est fermé', function () {
    $settings = app(OnlineSettings::class);
    $settings->enabled = false;
    $settings->save();

    $this->get(clientHome('agence=SOU'))->assertNotFound();
});

// --- Prix « à partir de » (StartingPrice) ------------------------------------------

it('lit le prix le plus bas des grilles à venir, la grille de l\'agence primant sur la grille commune', function () {
    $category = catalogueCategory('CIT', 'Citadine');
    $summer = catalogueSeason($this->admin, 'Été 2028', '2028-06-01', '2028-08-31');
    $past = catalogueSeason($this->admin, 'Hiver 2026', '2026-01-01', '2026-12-31');

    // Saison en cours : grille commune à 80, grille de Sousse à 90 (elle prime pour Sousse).
    catalogueGrid($this->admin, $category, $this->year, null, [[1, null, '80,000']]);
    catalogueGrid($this->admin, $category, $this->year, $this->sousse, [[1, 6, '100,000'], [7, null, '90,000']]);
    // Saison à venir : grille commune seulement.
    catalogueGrid($this->admin, $category, $summer, null, [[1, null, '120,000']]);
    // Saison terminée et grille inactive : ignorées.
    catalogueGrid($this->admin, $category, $past, null, [[1, null, '10,000']]);
    catalogueGrid($this->admin, catalogueCategory('BER', 'Berline'), $this->year, null, [[1, null, '5,000']], active: false);

    $prices = app(StartingPrice::class)->forCategories([$category->id], $this->sousse->id, CarbonImmutable::today());
    $djerba = app(StartingPrice::class)->forCategories([$category->id], $this->djerba->id, CarbonImmutable::today());

    expect($prices[$category->id]->toDecimalString())->toBe('90.000')
        ->and($djerba[$category->id]->toDecimalString())->toBe('80.000')
        ->and(app(StartingPrice::class)->forCategories([], $this->sousse->id, CarbonImmutable::today()))->toBe([]);
});

it('ne prend pas de prix dans une grille dont la validité est terminée', function () {
    $category = catalogueCategory('CIT', 'Citadine');
    app(SaveRatePlan::class)->handle(null, [
        'vehicle_category_id' => $category->id, 'season_id' => $this->year->id, 'agency_id' => null,
        'valid_from' => '2027-01-01', 'valid_to' => '2027-02-28', 'is_active' => true,
        'lines' => [['min_days' => 1, 'max_days' => null, 'daily_amount' => '50,000']],
    ], $this->admin);

    expect(app(StartingPrice::class)->forCategories([$category->id], $this->sousse->id, CarbonImmutable::today()))->toBe([]);
});

it('calcule les prix de toutes les catégories en un nombre fixe de requêtes', function () {
    $count = function (int $categories): int {
        foreach (range(1, $categories) as $i) {
            $category = catalogueCategory('C'.$categories.$i, 'Catégorie '.$categories.$i);
            catalogueGrid($this->admin, $category, $this->year, null, [[1, null, '90,000']]);
            catalogueVehicle($category, $this->sousse);
        }

        DB::flushQueryLog();
        DB::enableQueryLog();
        app(PublicCatalogue::class)
            ->categoriesAt(new CatalogueAgency('SOU', 'Sousse', 'Sousse'), CarbonImmutable::today());
        DB::disableQueryLog();

        return count(DB::getQueryLog());
    };

    expect($count(1))->toBe($count(4));
});

// --- Photo et contenus de la catégorie (D121, D21) ---------------------------------

it('sert la photo de la catégorie sur le domaine de l\'espace client, par une adresse relative', function () {
    Storage::fake(PublicFiles::DISK);
    $path = UploadedFile::fake()->image('citadine.png', 320, 200)->store(PublicFiles::CATEGORY_DIRECTORY, PublicFiles::DISK);

    $category = app(SaveVehicleCategory::class)->handle(null, ['code' => 'CIT', 'name' => 'Citadine', 'photo_path' => $path], $this->admin);
    catalogueGrid($this->admin, $category, $this->year, null, [[1, null, '95,000']]);
    catalogueVehicle($category, $this->sousse);

    // Dépôt PNG redessiné en WebP, l'original est effacé (lot S7).
    expect($category->photo_path)->toEndWith('.webp');
    Storage::disk(PublicFiles::DISK)->assertMissing($path);
    $relative = '/fichiers/public/'.$category->photo_path;

    $this->get(clientHome('agence=SOU'))->assertOk()->assertSee('src="'.$relative.'"', false);
    $this->get('http://'.config('aviator.client.domain').$relative)->assertOk()->assertHeader('Content-Type', 'image/webp');
});

it('ne sert pas une image du répertoire des catégories qui n\'est la photo d\'aucune catégorie', function () {
    Storage::fake(PublicFiles::DISK);
    $path = UploadedFile::fake()->image('orpheline.png')->store(PublicFiles::CATEGORY_DIRECTORY, PublicFiles::DISK);

    $this->get('/fichiers/public/'.$path)->assertNotFound();
});

it('refuse une photo hors du répertoire des catégories ou dont le contenu n\'est pas une image', function () {
    Storage::fake(PublicFiles::DISK);
    $outside = UploadedFile::fake()->image('a.png')->store(PublicFiles::COMPANY_DIRECTORY, PublicFiles::DISK);
    Storage::disk(PublicFiles::DISK)->put(PublicFiles::CATEGORY_DIRECTORY.'/faux.png', '<?php echo 1;');

    foreach ([$outside, PublicFiles::CATEGORY_DIRECTORY.'/faux.png', PublicFiles::CATEGORY_DIRECTORY.'/absente.png', '../.env'] as $path) {
        expect(fn () => app(SaveVehicleCategory::class)->handle(null, ['code' => 'CIT', 'name' => 'Citadine', 'photo_path' => $path], $this->admin))
            ->toThrow(ValidationException::class);
    }

    expect(VehicleCategory::query()->count())->toBe(0);
});

it('efface l\'ancienne photo du disque après le remplacement, et garde les contenus absents de la saisie', function () {
    Storage::fake(PublicFiles::DISK);
    $first = UploadedFile::fake()->image('a.png')->store(PublicFiles::CATEGORY_DIRECTORY, PublicFiles::DISK);
    $second = UploadedFile::fake()->image('b.jpg')->store(PublicFiles::CATEGORY_DIRECTORY, PublicFiles::DISK);

    $category = app(SaveVehicleCategory::class)->handle(null, [
        'code' => 'CIT', 'name' => 'Citadine', 'photo_path' => $first,
        'equipment' => ['Climatisation'], 'example_models' => 'Renault Clio',
    ], $this->admin);

    $photo = $category->photo_path;

    // Saisie sans les contenus du catalogue : inchangés.
    app(SaveVehicleCategory::class)->handle($category, ['code' => 'CIT', 'name' => 'Citadine éco'], $this->admin);
    $category->refresh();
    expect($category->photo_path)->toBe($photo)
        ->and($category->equipment)->toBe(['Climatisation'])
        ->and($category->example_models)->toBe('Renault Clio');

    app(SaveVehicleCategory::class)->handle($category, ['code' => 'CIT', 'name' => 'Citadine', 'photo_path' => [$second]], $this->admin);

    expect($category->refresh()->photo_path)->not->toBe($photo);
    expect(Storage::disk(PublicFiles::DISK)->files(PublicFiles::CATEGORY_DIRECTORY))->toBe([$category->photo_path]);
});

it('nettoie les équipements et en limite le nombre et la longueur', function () {
    $category = app(SaveVehicleCategory::class)->handle(null, [
        'code' => 'CIT', 'name' => 'Citadine', 'equipment' => [' Climatisation ', '', 'climatisation', '5 places'],
    ], $this->admin);

    expect($category->equipment)->toBe(['Climatisation', '5 places']);

    $tooMany = array_map(fn (int $i): string => 'Équipement '.$i, range(1, SaveVehicleCategory::MAX_EQUIPMENT + 1));

    foreach ([$tooMany, [str_repeat('x', 41)], 'Climatisation'] as $equipment) {
        expect(fn () => app(SaveVehicleCategory::class)->handle($category, ['code' => 'CIT', 'name' => 'Citadine', 'equipment' => $equipment], $this->admin))
            ->toThrow(ValidationException::class);
    }

    app(SaveVehicleCategory::class)->handle($category, ['code' => 'CIT', 'name' => 'Citadine', 'equipment' => []], $this->admin);
    expect($category->refresh()->equipment)->toBeNull();
});

it('refuse les contenus du catalogue à un agent d\'agence', function () {
    $category = catalogueCategory('CIT', 'Citadine');
    $agent = userWithProfile(Role::AgencyUser, ['agency_id' => $this->sousse->id]);

    expect(fn () => app(SaveVehicleCategory::class)->handle($category, ['code' => 'CIT', 'name' => 'Citadine', 'example_models' => 'Clio'], $agent))
        ->toThrow(SetupException::class);

    expect($category->refresh()->example_models)->toBeNull();
});
