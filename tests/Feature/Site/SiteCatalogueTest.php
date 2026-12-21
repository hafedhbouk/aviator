<?php

use App\Domain\Setup\Actions\SaveRatePlan;
use App\Domain\Setup\Actions\SaveSeason;
use App\Enums\VehicleStatus;
use App\Models\Agency;
use App\Models\Season;
use App\Models\Vehicle;
use App\Models\VehicleCategory;
use App\Settings\OnlineSettings;
use App\Support\Authorization\Role;
use Carbon\CarbonImmutable;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;

/*
 * Site public (avenant D122), lot S3 : une page par catégorie et par agence. Inconnue, inactive
 * ou site fermé : 404 ; prix de chaque agence lu dans les grilles ; nombre de requêtes fixe.
 */

uses(RefreshDatabase::class);

beforeEach(function () {
    Filament::setCurrentPanel(Filament::getPanel('admin'));
    $this->travelTo(CarbonImmutable::parse('2027-03-01 08:00'));
    $this->superAdmin = withTwoFactor(userWithProfile(Role::SuperAdmin));
    $this->season = app(SaveSeason::class)->handle(null, ['name' => 'Année 2027', 'starts_on' => '2027-01-01', 'ends_on' => '2027-12-31'], $this->superAdmin);
    $this->sousse = Agency::factory()->create(['code' => 'SOU', 'name' => 'Sousse', 'city' => 'Sousse', 'phone' => '73 225 410']);
    $this->djerba = Agency::factory()->create(['code' => 'DJE', 'name' => 'Djerba', 'city' => 'Djerba', 'phone' => '75 100 200']);
    $this->category = VehicleCategory::factory()->create([
        'code' => 'CIT', 'name' => 'Citadine', 'is_active' => true, 'example_models' => 'Clio, i10', 'equipment' => ['Climatisation'],
        'public_description' => '<b>Facile</b> à garer.', 'min_driver_age' => 23, 'min_license_years' => 3, 'deposit_amount' => '800.000',
        'included_km_per_day' => null, 'extra_km_amount' => null, 'insurance_excess_amount' => null,
    ]);
    catalogueSettings();
});

function catalogueSettings(bool $site = true, bool $area = true): void
{
    $settings = app(OnlineSettings::class);
    $settings->site_enabled = $site;
    $settings->enabled = $area;
    $settings->save();
}

/**
 * Contenu principal de la page, sans l'en-tête ni le pied de page du site.
 */
function catalogueMain(string $html): string
{
    $start = strpos($html, '<main');
    $end = strpos($html, '</main>');

    return $start === false || $end === false ? $html : substr($html, $start, $end - $start);
}

function catalogueUrl(string $path): string
{
    return 'http://'.config('aviator.client.domain').'/'.$path;
}

function ratePlan(VehicleCategory $category, Season $season, string $amount, ?Agency $agency = null): void
{
    app(SaveRatePlan::class)->handle(null, [
        'vehicle_category_id' => $category->id, 'season_id' => $season->id, 'agency_id' => $agency?->id,
        'valid_from' => '2027-01-01', 'valid_to' => null, 'is_active' => true,
        'lines' => [['min_days' => 1, 'max_days' => null, 'daily_amount' => $amount]],
    ], test()->superAdmin);
}

function parkedAt(Agency $agency, VehicleCategory $category, VehicleStatus $status = VehicleStatus::Available): void
{
    $vehicle = Vehicle::factory()->create(['vehicle_category_id' => $category->id, 'agency_id' => $agency->id]);
    $vehicle->forceFill(['status' => $status, 'current_agency_id' => $agency->id])->saveQuietly();
}

it('présente la catégorie, ses conditions et le prix de chaque agence qui la propose', function () {
    ratePlan($this->category, $this->season, '95,500');
    ratePlan($this->category, $this->season, '110', $this->djerba);
    parkedAt($this->sousse, $this->category);
    parkedAt($this->djerba, $this->category);
    Agency::factory()->create(['code' => 'SFX', 'name' => 'Sfax', 'city' => 'Sfax']);

    $html = $this->get(catalogueUrl('categories/CIT'))->assertOk()
        ->assertSee('Clio, i10 ou similaire')->assertSee('Climatisation')
        ->assertSee('&lt;b&gt;Facile&lt;/b&gt; à garer.', false)
        ->assertSeeInOrder(['Conditions de la catégorie', '23 ans', '3 ans minimum', '800,000', 'Prix par agence', 'Djerba', '110,000', 'Sousse', '95,500'])
        ->assertSee('?agence=SOU"', false)
        ->assertDontSee('Kilométrage inclus')->assertDontSee('Franchise')
        ->getContent();

    // Sfax n'a aucun véhicule de la catégorie : absente de la liste des prix (le pied de page
    // du site, lui, relie toutes les agences).
    expect(catalogueMain($html))->not->toContain(catalogueUrl('agences/SFX'));
});

it('affiche le kilométrage et la franchise une fois saisis', function () {
    ratePlan($this->category, $this->season, '95,500');
    parkedAt($this->sousse, $this->category);
    $this->category->update(['included_km_per_day' => 200, 'extra_km_amount' => '0.450', 'insurance_excess_amount' => '1500.000', 'deposit_amount' => null]);

    $this->get(catalogueUrl('categories/CIT'))->assertOk()
        ->assertSee('200 km par jour')->assertSee('0,450')->assertSee('Franchise en cas de dommage')
        ->assertSee('Montant fixé par l\'agence au départ');
});

it('répond 404 pour une catégorie inconnue, inactive, sans véhicule au parc ou sans prix', function () {
    $this->get(catalogueUrl('categories/CIT'))->assertNotFound();

    parkedAt($this->sousse, $this->category, VehicleStatus::Retired);
    ratePlan($this->category, $this->season, '95,500');
    $this->get(catalogueUrl('categories/CIT'))->assertNotFound();

    parkedAt($this->sousse, $this->category);
    $this->get(catalogueUrl('categories/CIT'))->assertOk();
    $this->get(catalogueUrl('categories/XYZ'))->assertNotFound();

    $this->sousse->update(['is_active' => false]);
    $this->get(catalogueUrl('categories/CIT'))->assertNotFound();

    $this->sousse->update(['is_active' => true]);
    $this->category->update(['is_active' => false]);
    $this->get(catalogueUrl('categories/CIT'))->assertNotFound();
});

it('présente l\'agence et ses seules catégories', function () {
    $other = VehicleCategory::factory()->create(['code' => 'SUV', 'name' => 'Grand SUV', 'is_active' => true]);
    foreach ([$this->category, $other] as $category) {
        ratePlan($category, $this->season, '95,500');
    }
    parkedAt($this->sousse, $this->category);
    parkedAt($this->djerba, $other);

    $html = $this->get(catalogueUrl('agences/SOU'))->assertOk()
        ->assertSee('Location de voitures à Sousse')->assertSee('73 225 410')
        ->assertSee(catalogueUrl('categories/CIT'), false)
        ->assertSee('?agence=SOU"', false)
        ->getContent();
    // Pied de page du site : toutes les catégories ; contenu de la page : celles de l'agence.
    expect(catalogueMain((string) $html))->not->toContain('Grand SUV');

    $this->get(catalogueUrl('agences/XXX'))->assertNotFound();
    $this->sousse->update(['is_active' => false]);
    $this->get(catalogueUrl('agences/SOU'))->assertNotFound();
});

it('propose le téléphone au lieu de « Réserver » quand l\'espace client est fermé', function () {
    ratePlan($this->category, $this->season, '95,500');
    parkedAt($this->sousse, $this->category);
    catalogueSettings(area: false);

    foreach (['categories/CIT', 'agences/SOU'] as $path) {
        $this->get(catalogueUrl($path))->assertOk()
            ->assertSee('Appeler 73 225 410')->assertSee('href="tel:73225410"', false)
            ->assertDontSee('Réserver');
    }
});

it('reste fermé avec le site public, sans lien depuis l\'espace client', function () {
    ratePlan($this->category, $this->season, '95,500');
    parkedAt($this->sousse, $this->category);

    $category = catalogueUrl('categories/CIT');
    $agency = catalogueUrl('agences/SOU');
    $this->get(catalogueUrl(''))->assertSee($agency, false);
    $this->get(catalogueUrl('?agence=SOU'))->assertSee($category, false);
    $this->get(catalogueUrl('agences'))->assertSee($agency, false);

    catalogueSettings(site: false);
    $this->get($category)->assertNotFound();
    $this->get($agency)->assertNotFound();
    $this->get(catalogueUrl('?agence=SOU'))->assertOk()->assertDontSee($category, false)->assertDontSee($agency, false);
    $this->get(catalogueUrl('agences'))->assertOk()->assertDontSee($agency, false);
});

it('garde un nombre de requêtes fixe quand agences et catégories augmentent', function () {
    $count = function (string $path): int {
        $this->get(catalogueUrl($path))->assertOk();
        DB::flushQueryLog();
        DB::enableQueryLog();
        $this->get(catalogueUrl($path))->assertOk();
        DB::disableQueryLog();

        return count(DB::getQueryLog());
    };

    ratePlan($this->category, $this->season, '95,500');
    parkedAt($this->sousse, $this->category);
    $before = [$count('categories/CIT'), $count('agences/SOU')];

    foreach (range(1, 4) as $i) {
        $category = VehicleCategory::factory()->create(['code' => "CAT{$i}", 'name' => "Catégorie {$i}", 'is_active' => true]);
        ratePlan($category, $this->season, '80');
        parkedAt($this->sousse, $category);
        parkedAt(Agency::factory()->create(['code' => "AG{$i}", 'name' => "Agence {$i}", 'city' => "Ville {$i}"]), $this->category);
    }

    expect([$count('categories/CIT'), $count('agences/SOU')])->toBe($before);
});
