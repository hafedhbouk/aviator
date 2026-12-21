<?php

use App\Domain\Availability\Period;
use App\Domain\Pricing\QuoteCalculator;
use App\Domain\Setup\Actions\SaveRatePlan;
use App\Domain\Setup\Actions\SaveSeason;
use App\Enums\VehicleStatus;
use App\Models\Agency;
use App\Models\Season;
use App\Models\Vehicle;
use App\Models\VehicleCategory;
use App\Settings\OnlineSettings;
use App\Support\Authorization\Role;
use App\Support\Money\Money;
use App\Support\Ui\Format;
use Carbon\CarbonImmutable;
use Database\Seeders\FiscalReferenceSeeder;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;

/*
 * Refonte du site public, lot R4 : page des tarifs. Prix « dès » de chaque catégorie dans chaque
 * agence, lus dans les grilles ; égaux au prix journalier du devis pour la même période (RG-18).
 */

uses(RefreshDatabase::class);

beforeEach(function () {
    Filament::setCurrentPanel(Filament::getPanel('admin'));
    $this->seed(FiscalReferenceSeeder::class);
    $this->travelTo(CarbonImmutable::parse('2027-03-01 08:00'));
    $this->admin = withTwoFactor(userWithProfile(Role::SuperAdmin));
    $this->low = app(SaveSeason::class)->handle(null, ['name' => 'Basse 2027', 'starts_on' => '2027-03-01', 'ends_on' => '2027-06-30'], $this->admin);
    $this->high = app(SaveSeason::class)->handle(null, ['name' => 'Haute 2027', 'starts_on' => '2027-07-01', 'ends_on' => '2027-08-31'], $this->admin);
    $this->sousse = Agency::factory()->create(['code' => 'SOU', 'name' => 'Sousse', 'city' => 'Sousse']);
    $this->djerba = Agency::factory()->create(['code' => 'DJE', 'name' => 'Djerba', 'city' => 'Djerba']);
    $settings = app(OnlineSettings::class);
    $settings->site_enabled = true;
    $settings->enabled = true;
    $settings->save();
});

function pricesUrl(): string
{
    return 'http://'.config('aviator.client.domain').'/tarifs';
}

/**
 * @param  list<string>  $amounts  prix journaliers des tranches 1 à 6 jours, puis 7 jours et plus
 */
function pricesGrid(VehicleCategory $category, Season $season, array $amounts, ?Agency $agency = null): void
{
    app(SaveRatePlan::class)->handle(null, [
        'vehicle_category_id' => $category->id, 'season_id' => $season->id, 'agency_id' => $agency?->id,
        'valid_from' => '2027-01-01', 'valid_to' => null, 'is_active' => true,
        'lines' => [
            ['min_days' => 1, 'max_days' => 6, 'daily_amount' => $amounts[0]],
            ['min_days' => 7, 'max_days' => null, 'daily_amount' => $amounts[1]],
        ],
    ], test()->admin);
}

function pricesParked(VehicleCategory $category, Agency $agency): void
{
    $vehicle = Vehicle::factory()->create(['vehicle_category_id' => $category->id, 'agency_id' => $agency->id]);
    $vehicle->forceFill(['status' => VehicleStatus::Available, 'current_agency_id' => $agency->id])->saveQuietly();
}

/**
 * Montants affichés dans le tableau, ligne par ligne.
 *
 * @return list<string>
 */
function pricesShown(string $html): array
{
    $table = substr($html, (int) strpos($html, '<table'), (int) strpos($html, '</table>') - (int) strpos($html, '<table'));
    preg_match_all('/<strong class="font-extrabold text-marine">([^<]+)</', $table, $found);

    return $found[1];
}

it('affiche le prix « dès » égal au prix journalier du devis pour la même période', function () {
    $category = VehicleCategory::factory()->create(['code' => 'CIT', 'name' => 'Citadine', 'is_active' => true]);
    pricesGrid($category, $this->low, ['95,000', '80,000']);
    pricesGrid($category, $this->high, ['130,000', '115,000']);
    pricesGrid($category, $this->low, ['99,000', '85,500'], $this->djerba);
    pricesParked($category, $this->sousse);
    pricesParked($category, $this->djerba);

    $html = (string) $this->get(pricesUrl())->assertOk()
        ->assertSee('Tarifs de location')
        ->assertSeeInOrder(['Djerba', 'Sousse', 'Citadine'])
        ->getContent();

    expect(pricesShown($html))->toBe([Format::money(Money::of('85.500')), Format::money(Money::of('80.000'))]);

    // Le devis de 7 jours en basse saison donne ces mêmes prix journaliers, agence par agence.
    $quotes = app(QuoteCalculator::class);
    foreach ([[$this->djerba, '85.500'], [$this->sousse, '80.000']] as [$agency, $daily]) {
        $quote = $quotes->quote($category->id, $agency->id, Period::between('2027-04-05 10:00', '2027-04-12 10:00'));

        expect(array_unique(array_map(fn (array $day): string => $day['daily_amount']->toDecimalString(), $quote->days)))->toBe([$daily]);
    }
});

it('laisse vide la case d\'une agence où la catégorie n\'est pas proposée, et écarte une catégorie sans prix', function () {
    $city = VehicleCategory::factory()->create(['code' => 'CIT', 'name' => 'Citadine', 'is_active' => true, 'sort_order' => 1]);
    $suv = VehicleCategory::factory()->create(['code' => 'SUV', 'name' => 'SUV compact', 'is_active' => true, 'sort_order' => 2]);
    $van = VehicleCategory::factory()->create(['code' => 'VAN', 'name' => 'Monospace', 'is_active' => true, 'sort_order' => 3]);
    pricesGrid($city, $this->low, ['95,000', '80,000']);
    pricesGrid($suv, $this->low, ['140,000', '120,000']);
    pricesParked($city, $this->sousse);
    pricesParked($city, $this->djerba);
    pricesParked($suv, $this->sousse);
    pricesParked($van, $this->sousse);

    $html = (string) $this->get(pricesUrl())->assertOk()
        ->assertSeeInOrder(['Citadine', 'SUV compact', 'Non proposée dans cette agence'])
        ->getContent();

    expect(pricesShown($html))->toHaveCount(3)
        ->and(substr($html, (int) strpos($html, '<table'), (int) strpos($html, '</table>') - (int) strpos($html, '<table')))->not->toContain('Monospace');
});

it('garde un nombre de requêtes fixe quand catégories et agences augmentent', function () {
    $count = function (): int {
        DB::flushQueryLog();
        DB::enableQueryLog();
        $this->get(pricesUrl())->assertOk();
        DB::disableQueryLog();

        return count(DB::getQueryLog());
    };

    $first = VehicleCategory::factory()->create(['code' => 'CIT', 'name' => 'Citadine', 'is_active' => true]);
    pricesGrid($first, $this->low, ['95,000', '80,000']);
    pricesParked($first, $this->sousse);
    $count();
    $before = $count();

    foreach (range(1, 4) as $i) {
        $agency = Agency::factory()->create(['code' => "AG{$i}", 'name' => "Agence {$i}", 'city' => "Ville {$i}"]);
        $category = VehicleCategory::factory()->create(['code' => "CA{$i}", 'name' => "Catégorie {$i}", 'is_active' => true]);
        pricesGrid($category, $this->low, ['100,000', '90,000'], $agency);
        pricesParked($category, $agency);
        pricesParked($first, $agency);
    }

    expect($count())->toBe($before);
});

it('reste introuvable site fermé, et entre au menu du site ouvert', function () {
    $category = VehicleCategory::factory()->create(['code' => 'CIT', 'name' => 'Citadine', 'is_active' => true]);
    pricesGrid($category, $this->low, ['95,000', '80,000']);
    pricesParked($category, $this->sousse);

    $this->get('http://'.config('aviator.client.domain').'/')->assertOk()
        ->assertSee('href="'.route('client.prices').'"', false);

    $settings = app(OnlineSettings::class);
    $settings->site_enabled = false;
    $settings->save();

    $this->get(pricesUrl())->assertNotFound();
});
