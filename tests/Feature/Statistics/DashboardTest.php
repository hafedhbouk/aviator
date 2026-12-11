<?php

use App\Domain\Statistics\DashboardIndicators;
use App\Domain\Statistics\MonthlyVehicleKpis;
use App\Filament\Pages\DailyMovements;
use App\Filament\Pages\Dashboard;
use App\Models\Agency;
use App\Models\Vehicle;
use App\Models\VehicleCategory;
use App\Support\Authorization\Role;
use App\Support\Money\Money;
use App\Support\Ui\ChartScale;
use App\Support\Ui\DashboardView;
use Brick\Math\BigDecimal;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Exceptions;
use Livewire\Livewire;

uses(RefreshDatabase::class);

/*
 * Phase 9, lot L8 : tableaux de bord du super admin et de l'admin du siège (fiche UI 10),
 * carte « Activité de l'agence » d'« Aujourd'hui ». Agrégat posé à la main pour
 * décembre 2026 (mois en cours) et novembre 2026 ; deux agences.
 */

beforeEach(function () {
    CarbonImmutable::setTestNow('2026-12-06 10:00');
    $this->sfax = Agency::factory()->create(['code' => 'SFX', 'name' => 'Sfax']);
    $this->sousse = Agency::factory()->create(['code' => 'SOU', 'name' => 'Sousse']);
    $this->city = VehicleCategory::factory()->create(['name' => 'Citadine']);
    $this->suv = VehicleCategory::factory()->create(['name' => 'SUV']);
    $this->superAdmin = withTwoFactor(userWithProfile(Role::SuperAdmin));
    $this->admin = withTwoFactor(userWithProfile(Role::Admin));
    $this->agent = userWithProfile(Role::AgencyUser, ['agency_id' => $this->sfax->id]);

    $this->a = Vehicle::factory()->create(['agency_id' => $this->sfax->id, 'vehicle_category_id' => $this->suv->id, 'plate_number' => '231 TU 1407', 'brand' => 'Hyundai', 'model' => 'Tucson', 'acquired_on' => '2024-01-01']);
    $this->b = Vehicle::factory()->create(['agency_id' => $this->sousse->id, 'vehicle_category_id' => $this->city->id, 'plate_number' => '219 TU 7720', 'brand' => 'VW', 'model' => 'Golf', 'acquired_on' => '2024-01-01']);
    DB::table(MonthlyVehicleKpis::TABLE)->delete();

    $this->kpi = fn (Vehicle $vehicle, string $month, array $values) => DB::table(MonthlyVehicleKpis::TABLE)->insert([
        'vehicle_id' => $vehicle->id, 'agency_id' => $vehicle->agency_id, 'vehicle_category_id' => $vehicle->vehicle_category_id,
        'month' => $month, 'is_dirty' => false, 'computed_at' => '2026-12-06 02:30:00', ...$values,
    ]);
    ($this->kpi)($this->a, '2026-12-01', ['revenue_excl_tax' => '3000.000', 'charge_leasing' => '1000.000', 'rented_days' => 4, 'available_days' => 6, 'contracts_count' => 3]);
    ($this->kpi)($this->b, '2026-12-01', ['revenue_excl_tax' => '1000.000', 'charge_repair' => '1500.000', 'rented_days' => 2, 'available_days' => 6, 'contracts_count' => 1]);
    ($this->kpi)($this->a, '2026-11-01', ['revenue_excl_tax' => '2000.000', 'rented_days' => 20, 'available_days' => 30, 'contracts_count' => 5]);
});

afterEach(fn () => CarbonImmutable::setTestNow());

it('affiche au super admin les tuiles, les agences, le parc et la rentabilité du mois en cours', function (): void {
    $this->actingAs($this->superAdmin)->get(Dashboard::getUrl())
        ->assertOk()
        ->assertSee('Vue d’ensemble des agences · décembre 2026, comparé à décembre 2025')
        ->assertSeeInOrder(['Chiffre d’affaires HT', "4\u{202F}000,000 DT", 'Marge estimée', "1\u{202F}500,000 DT", 'Taux d’utilisation', "50,0\u{202F}%", 'Impayés', 'Cautions en cours', 'Hors CA'])
        ->assertSee('— vs déc. 2025')                         // aucun historique en décembre 2025
        ->assertSeeInOrder(['Comparaison des 2 agences', 'Sfax', "3\u{202F}000,000 DT", 'Sousse', "1\u{202F}000,000 DT"])
        ->assertSee('Part du CA du mois')
        ->assertSee("Sfax 75,0\u{202F}%", false)
        ->assertSeeInOrder(['Parc aujourd’hui', '2 véhicules', 'Ouvrir le planning'])
        ->assertSeeInOrder(['Rentabilité par véhicule', 'Plus rentables', 'Hyundai Tucson', 'À revoir (I-10)', 'VW Golf · 219 TU 7720', 'Marge négative sur 12 mois'])
        ->assertSee('Estimation de gestion, pas un résultat comptable')
        ->assertSee('Retards et échéances')
        ->assertSee('Chiffre d’affaires HT par mois')
        ->assertDontSee('À traiter au siège');
});

it('montre la variation N-1 quand l’année précédente existe, et la masque sans comparaison', function (): void {
    ($this->kpi)($this->a, '2025-12-01', ['revenue_excl_tax' => '2000.000', 'rented_days' => 3, 'available_days' => 6, 'contracts_count' => 2]);
    $this->actingAs($this->superAdmin);

    // CA 4 000 contre 2 000 : +100 % ; utilisation 50 % contre 50 % : stable.
    Livewire::test(Dashboard::class)
        ->assertSee("▲ +100,0\u{202F}% vs déc. 2025")
        ->assertSee('● stable');

    Livewire::test(Dashboard::class)->set('compare', false)
        ->assertDontSee('vs déc. 2025')
        ->assertDontSee('comparé à')
        ->assertSee('Hors CA');
});

it('filtre sur le mois, l’année et la catégorie choisis, jamais dans le futur', function (): void {
    $this->actingAs($this->superAdmin);

    Livewire::withQueryParams(['mois' => 11, 'annee' => 2026])->test(Dashboard::class)
        ->assertSet('month', 11)
        ->assertSee('Vue d’ensemble des agences · novembre 2026')
        ->assertSee("2\u{202F}000,000 DT");

    Livewire::withQueryParams(['categorie' => $this->city->id])->test(Dashboard::class)
        ->assertSee('Comparaison des 1 agences')
        ->assertSeeInOrder(['Chiffre d’affaires HT', "1\u{202F}000,000 DT"])
        ->assertSee('1 véhicule');

    // Année hors du filtre : année en cours ; catégorie inconnue retirée ; mois invalide : mois en cours.
    Livewire::withQueryParams(['mois' => 3, 'annee' => 2027, 'categorie' => 999])->test(Dashboard::class)
        ->assertSet('month', 3)->assertSet('year', 2026)->assertSet('category', null);
    Livewire::test(Dashboard::class)->set('month', 13)->assertSet('month', 12);

    // Mois futur de l'année en cours : ramené au mois en cours.
    CarbonImmutable::setTestNow('2026-06-15 10:00');
    Livewire::withQueryParams(['mois' => 9, 'annee' => 2026])->test(Dashboard::class)
        ->assertSet('month', 6)->assertSet('year', 2026);
});

it('isole une carte en erreur : « Indicateur indisponible », le reste de la page s’affiche', function (): void {
    Exceptions::fake();
    $failure = new RuntimeException('agrégat illisible');
    $indicators = Mockery::mock(app(DashboardIndicators::class));
    $indicators->shouldReceive('summary')->andThrow($failure);
    $this->app->instance(DashboardIndicators::class, $indicators);

    $this->actingAs($this->superAdmin);
    Livewire::test(Dashboard::class)
        ->assertSee('Indicateur indisponible')
        ->assertSee('Réessayer')
        ->assertDontSee('Cautions en cours')
        ->assertSee('Comparaison des 2 agences')
        ->assertSee('Rentabilité par véhicule')
        ->assertSee('Retards et échéances');

    Exceptions::assertReported(fn (RuntimeException $exception): bool => $exception === $failure);
});

it('donne à l’admin du siège « À traiter au siège », avec la carte des exports comptables', function (): void {
    $this->actingAs($this->admin)->get(Dashboard::getUrl())
        ->assertOk()
        ->assertSeeInOrder(['À traiter au siège', 'Exports pour l’expert-comptable', 'Novembre à préparer', 'Octobre 2026', 'Période ouverte', 'Factures et avoirs de novembre', 'Encaissements de novembre', 'Préparer l’export de novembre'])
        ->assertSeeInOrder(['Loyers de leasing du mois', 'Impayés à relancer'])
        ->assertSee('Chiffre d’affaires HT')
        ->assertDontSee('attendent votre approbation');
});

it('montre à l’agence l’activité du mois de son agence seule sur « Aujourd’hui »', function (): void {
    $this->actingAs($this->agent)->get(DailyMovements::getUrl())
        ->assertOk()
        ->assertSeeInOrder(['Activité de l’agence · décembre', 'CA HT', "3\u{202F}000,000 DT", 'Contrats', '3', 'Taux d’utilisation', "66,7\u{202F}%", 'Impayés', '0,000 DT', 'Statistiques'])
        ->assertDontSee("4\u{202F}000,000 DT")
        ->assertDontSee("1\u{202F}000,000 DT");
});

it('dessine la courbe du CA : axe arrondi, points centrés, N-1 seulement avec historique', function (): void {
    // 48 250,500 ÷ 4 → pas de 20 000 → axe de 0 à 80 000 (comme la maquette).
    expect((string) ChartScale::niceMax(['48250.500', '44600']))->toBe('80000')
        ->and((string) ChartScale::niceMax([Money::of('120'), null]))->toBe('200')
        ->and((string) ChartScale::niceMax([0, null]))->toBe('4')
        ->and(ChartScale::polyline(['0', '50', '100'], BigDecimal::of(100)))->toBe('16.7,100.0 50.0,50.0 83.3,0.0');

    $month = CarbonImmutable::parse('2026-11-01');
    $rows = [
        ['month' => $month->subMonth(), 'current' => Money::of('1000'), 'previous' => null],
        ['month' => $month, 'current' => Money::of('2000'), 'previous' => null],
    ];
    $line = DashboardView::revenueLine($rows);

    expect($line['previous'])->toBeNull()
        ->and($line['current'])->toBe('25.0,50.0 75.0,0.0')
        ->and($line['ticks'])->toBe(['0 k', '0,5 k', '1 k', '1,5 k', '2 k'])
        ->and($line['items'][1]['detail'])->toBe("nov. 2026 · 2\u{202F}000,000 DT")
        ->and($line['legend'])->toBe(['current' => '2026', 'previous' => '2025']);

    $rows[1]['previous'] = Money::of('1600');
    $rows[0]['previous'] = Money::zero();
    $withPrevious = DashboardView::revenueLine($rows);

    expect($withPrevious['previous'])->toBe('25.0,100.0 75.0,20.0')
        ->and($withPrevious['items'][1]['detail'])->toBe("nov. 2026 · 2\u{202F}000,000 DT · N-1 1\u{202F}600,000 DT · +25,0\u{202F}%");
});
