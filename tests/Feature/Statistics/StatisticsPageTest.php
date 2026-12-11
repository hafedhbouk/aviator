<?php

use App\Domain\Statistics\Jobs\RecomputeKpiMonth;
use App\Domain\Statistics\MonthlyVehicleKpis;
use App\Domain\Statistics\StatisticsBoard;
use App\Domain\Statistics\StatisticsExport;
use App\Domain\Statistics\StatisticsPeriod;
use App\Domain\Statistics\StatisticsTab;
use App\Filament\Pages\StatisticsPage;
use App\Models\Agency;
use App\Models\Vehicle;
use App\Models\VehicleCategory;
use App\Support\Authorization\Role;
use Carbon\CarbonImmutable;
use Filament\Actions\Testing\TestAction;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Livewire\Livewire;
use OpenSpout\Reader\XLSX\Reader;

uses(RefreshDatabase::class);

/*
 * Phase 9, lot L7 : page « Statistiques » (fiche UI 17, D83, D84). Agrégat posé à la main
 * pour novembre 2026 (et novembre 2025 pour la comparaison N-1) ; deux agences.
 */

beforeEach(function () {
    CarbonImmutable::setTestNow('2026-12-06 10:00');
    $this->sfax = Agency::factory()->create(['code' => 'SFX', 'name' => 'Sfax']);
    $this->sousse = Agency::factory()->create(['code' => 'SOU', 'name' => 'Sousse']);
    $this->city = VehicleCategory::factory()->create(['name' => 'Citadine']);
    $this->superAdmin = withTwoFactor(userWithProfile(Role::SuperAdmin));
    $this->admin = withTwoFactor(userWithProfile(Role::Admin));
    $this->agent = userWithProfile(Role::AgencyUser, ['agency_id' => $this->sfax->id]);

    $this->a = Vehicle::factory()->create(['agency_id' => $this->sfax->id, 'vehicle_category_id' => $this->city->id, 'plate_number' => '231 TU 1407', 'brand' => 'Hyundai', 'model' => 'Tucson', 'acquired_on' => '2024-01-01']);
    $this->b = Vehicle::factory()->create(['agency_id' => $this->sousse->id, 'vehicle_category_id' => $this->city->id, 'plate_number' => '219 TU 7720', 'brand' => 'VW', 'model' => 'Golf', 'acquired_on' => '2024-01-01']);
    DB::table(MonthlyVehicleKpis::TABLE)->delete();

    $this->kpi = fn (Vehicle $vehicle, string $month, array $values) => DB::table(MonthlyVehicleKpis::TABLE)->insert([
        'vehicle_id' => $vehicle->id, 'agency_id' => $vehicle->agency_id, 'vehicle_category_id' => $vehicle->vehicle_category_id,
        'month' => $month, 'is_dirty' => false, 'computed_at' => '2026-12-06 02:30:00', ...$values,
    ]);
    ($this->kpi)($this->a, '2026-11-01', ['revenue_excl_tax' => '3000.000', 'charge_leasing' => '1000.000', 'rented_days' => 21, 'available_days' => 30, 'contracts_count' => 4]);
    ($this->kpi)($this->b, '2026-11-01', ['revenue_excl_tax' => '800.000', 'charge_repair' => '1200.000', 'rented_days' => 9, 'available_days' => 30, 'contracts_count' => 2]);
});

afterEach(fn () => CarbonImmutable::setTestNow());

it('ouvre les quatre onglets au siège, sur les douze derniers mois complets', function (): void {
    $this->actingAs($this->superAdmin)->get(StatisticsPage::getUrl())
        ->assertOk()
        ->assertSeeInOrder(['Rentabilité', 'Activité et agences', 'Charges et leasing', 'Clients et risques'])
        ->assertSee('Déc. 2025 → nov. 2026')
        ->assertSee('Classement des véhicules')
        ->assertSee('Hyundai Tucson')
        ->assertSee("3\u{202F}800,000 DT")          // CA HT des deux véhicules
        ->assertSee("+1\u{202F}600,000 DT")         // marge : 3 800 − 2 200
        ->assertSee("+200,0\u{202F}%")              // Tucson : 2 000 ÷ 1 000
        ->assertSee('marge négative')        // Golf : 800 − 1 200
        ->assertSee('Calculé le 06/12/2026')
        ->assertSee('estimation de gestion', false);
});

it('affiche « — » pour N-1 sans historique, puis la variation quand l’année précédente existe', function (): void {
    $this->actingAs($this->admin);
    $page = Livewire::withQueryParams(['tab' => 'activite', 'period' => 'm:2026-11'])->test(StatisticsPage::class);

    $page->assertSee('Novembre 2026')->assertSee('— vs N-1')->assertDontSee('▲');

    ($this->kpi)($this->a, '2025-11-01', ['revenue_excl_tax' => '1000.000', 'rented_days' => 15, 'available_days' => 30, 'contracts_count' => 2]);
    ($this->kpi)($this->b, '2025-11-01', ['revenue_excl_tax' => '500.000', 'rented_days' => 9, 'available_days' => 30, 'contracts_count' => 1]);

    // Utilisation : 30 ÷ 60 = 50 % ; N-1 : 24 ÷ 60 = 40 % → +10 points. Sfax : 70 %, N-1 15 ÷ 30 = 50 %.
    Livewire::withQueryParams(['tab' => 'activite', 'period' => 'm:2026-11'])->test(StatisticsPage::class)
        ->assertSee("50,0\u{202F}%")
        ->assertSee('▲ +10,0 pts vs N-1')
        ->assertSee("70,0\u{202F}%")
        ->assertSee("N-1 50,0\u{202F}%", false);
});

it('ne donne à l’utilisateur d’agence que l’activité de son agence, sans export ni recalcul', function (): void {
    $this->actingAs($this->agent)->get(StatisticsPage::getUrl())
        ->assertOk()
        ->assertSee('Activité et agences')
        ->assertDontSee('Charges et leasing')
        ->assertDontSee('Clients et risques')
        ->assertDontSee('Exporter en Excel')
        ->assertDontSee('Recalculer')
        ->assertSee('Sfax')
        ->assertDontSee('Sousse');

    foreach (['rentabilite', 'charges', 'clients'] as $tab) {
        $this->actingAs($this->agent)->get(StatisticsPage::getUrl(['tab' => $tab]))->assertForbidden();
    }

    // Changer d'onglet par Livewire est refusé aussi.
    Livewire::test(StatisticsPage::class)->set('tab', 'rentabilite')->assertForbidden();

    // Une agence hors de sa portée dans l'adresse est retirée du filtre.
    Livewire::withQueryParams(['agency' => $this->sousse->id])->test(StatisticsPage::class)->assertSet('agency', null);

    expect(fn () => app(StatisticsExport::class)->export($this->agent, StatisticsTab::Activity, StatisticsPeriod::fromKey(null), StatisticsPeriod::fromKey(null)->filter(), false))
        ->toThrow(AuthorizationException::class);
    expect(fn () => app(StatisticsBoard::class)->requestRecompute($this->agent, StatisticsPeriod::fromKey(null)->filter()))
        ->toThrow(AuthorizationException::class);
});

it('exporte en Excel les valeurs de l’écran, montants en texte', function (): void {
    $this->actingAs($this->admin);
    $period = StatisticsPeriod::fromKey('m:2026-11');
    $file = app(StatisticsExport::class)->export($this->admin, StatisticsTab::Profitability, $period, $period->filter(), true);

    $reader = new Reader;
    $reader->open($file['path']);
    $sheets = [];
    foreach ($reader->getSheetIterator() as $sheet) {
        foreach ($sheet->getRowIterator() as $row) {
            $sheets[$sheet->getName()][] = $row->toArray();
        }
    }
    $reader->close();
    unlink($file['path']);

    $byLabel = collect($sheets['Rentabilité'])->keyBy(fn (array $row): string => (string) $row[0]);
    $ranking = $sheets['Classement des véhicules'];

    // Mêmes valeurs qu'à l'écran (3 800,000 DT, +1 600,000 DT, +200,0 %, point mort 7 j/mois) ;
    // pas d'historique en novembre 2025 : variation « — ».
    expect(array_keys($sheets))->toBe(['Rentabilité', 'Classement des véhicules'])
        ->and($byLabel['Chiffre d\'affaires HT'])->toBe(['Chiffre d\'affaires HT', '3800.000', '—'])
        ->and($byLabel['Marge estimée'])->toBe(['Marge estimée', '1600.000', '—'])
        ->and($ranking[0][0])->toBe('Rang')
        ->and($ranking[1])->toEqual([1, '231 TU 1407 · Hyundai Tucson', 'Sfax', '3000.000', '1000.000', '2000.000', '200.0', 7, ''])
        ->and($ranking[2][8])->toBe('marge négative');

    $this->get(StatisticsPage::getUrl(['period' => 'm:2026-11']))
        ->assertSee("3\u{202F}800,000 DT")->assertSee("+1\u{202F}600,000 DT")->assertSee("+200,0\u{202F}%")->assertSee('7 j/mois');

    // Le bouton de la page envoie le fichier.
    Livewire::withQueryParams(['period' => 'm:2026-11'])->test(StatisticsPage::class)
        ->callAction(TestAction::make('export'))
        ->assertFileDownloaded();
});

it('réserve l’export nominatif des meilleurs clients au super admin', function (): void {
    $this->actingAs($this->admin);
    Livewire::withQueryParams(['tab' => 'clients'])->test(StatisticsPage::class)->assertActionHidden(TestAction::make('exportTopCustomers'));

    $this->actingAs($this->superAdmin);
    Livewire::withQueryParams(['tab' => 'clients'])->test(StatisticsPage::class)
        ->assertActionVisible(TestAction::make('exportTopCustomers'))
        ->assertSee('Meilleurs clients')
        ->assertSee('Impayés par ancienneté');
});

it('demande un recalcul par mois de la période, traité par la file', function (): void {
    Queue::fake();
    $this->actingAs($this->admin);

    Livewire::withQueryParams(['period' => '12m:2026-11'])->test(StatisticsPage::class)
        ->call('recompute')
        ->assertNotified('Recalcul demandé pour 12 mois.');

    Queue::assertPushed(RecomputeKpiMonth::class, 12);
    Queue::assertPushed(RecomputeKpiMonth::class, fn (RecomputeKpiMonth $job): bool => $job->month === '2025-12-01');
});

it('rend les onglets Charges et Clients, et le graphique des engagements avec « Voir en tableau »', function (): void {
    $this->actingAs($this->superAdmin);

    Livewire::withQueryParams(['tab' => 'charges', 'period' => 'm:2026-11'])->test(StatisticsPage::class)
        ->assertSee('Engagements de leasing et de crédit à venir')
        ->assertSee('Loyers de leasing')
        ->assertSee('Réparations et pièces')
        ->assertSee('Voir en tableau');

    Livewire::withQueryParams(['tab' => 'activite', 'period' => 'm:2026-11'])->test(StatisticsPage::class)
        ->set('metric', 'revenue')
        ->assertSee("3\u{202F}000,000 DT")
        ->assertSee('Comparaison des agences');
});

it('lit les périodes du filtre et revient au défaut pour une clé illisible ou future', function (): void {
    $today = CarbonImmutable::parse('2026-12-06');

    expect(StatisticsPeriod::fromKey('m:2026-11', $today)->label())->toBe('Novembre 2026')
        ->and(StatisticsPeriod::fromKey('y:2026', $today)->to()->format('Y-m'))->toBe('2026-12')
        ->and(StatisticsPeriod::fromKey('y:2025', $today)->label())->toBe('Année 2025')
        ->and(StatisticsPeriod::fromKey('12m:2026-11', $today)->from()->format('Y-m'))->toBe('2025-12')
        ->and(StatisticsPeriod::fromKey('m:2027-02', $today)->key())->toBe('12m:2026-11')
        ->and(StatisticsPeriod::fromKey('n\'importe quoi', $today)->key())->toBe('12m:2026-11')
        ->and(StatisticsPeriod::fromKey('m:2026-11', $today)->previousLabel())->toBe('novembre 2025');
});
