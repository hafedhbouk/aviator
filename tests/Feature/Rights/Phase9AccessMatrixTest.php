<?php

use App\Domain\Statistics\Jobs\RecomputeKpiMonth;
use App\Domain\Statistics\MonthlyVehicleKpis;
use App\Filament\Pages\Dashboard;
use App\Filament\Pages\Settings\LogRetentionSettingsPage;
use App\Filament\Pages\Settings\NumberingSettingsPage;
use App\Filament\Pages\Settings\StatisticsSettingsPage;
use App\Filament\Pages\Settings\StorageSettingsPage;
use App\Filament\Pages\StatisticsPage;
use App\Filament\Resources\ActivityLogs\ActivityLogResource;
use App\Filament\Resources\Users\UserResource;
use App\Models\Agency;
use App\Models\Vehicle;
use App\Models\VehicleCategory;
use App\Support\Authorization\Permission;
use App\Support\Authorization\Role;
use Carbon\CarbonImmutable;
use Filament\Actions\Testing\TestAction;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Livewire\Livewire;
use Spatie\Activitylog\Models\Activity;

uses(RefreshDatabase::class);

/*
 * Droits de la phase 9 (lot L18) : matrice par requête réelle des trois profils sur les écrans
 * de la phase (statistiques et leurs onglets, véhicule filtré, tableau de bord, réglages,
 * numérotation, utilisateurs, journal d'audit, appareils de push), capacités tirées des
 * permissions réelles, et requêtes Livewire rejouées par l'agent (onglet, recalcul, export).
 * Le parcours de toutes les routes sans paramètre est dans RouteSweepTest ; les règles
 * détaillées restent dans tests/Feature/Statistics, Admin et Mobile.
 */

beforeEach(function () {
    CarbonImmutable::setTestNow('2026-12-06 10:00');

    $this->sfax = Agency::factory()->create(['code' => 'SFX', 'name' => 'Sfax']);
    $this->sousse = Agency::factory()->create(['code' => 'SOU', 'name' => 'Sousse']);
    $this->users = [
        'super admin' => withTwoFactor(userWithProfile(Role::SuperAdmin)),
        'admin' => withTwoFactor(userWithProfile(Role::Admin)),
        'agent de Sfax' => userWithProfile(Role::AgencyUser, ['agency_id' => $this->sfax->id]),
    ];

    $category = VehicleCategory::factory()->create(['name' => 'Citadine']);
    $this->sfaxVehicle = Vehicle::factory()->create(['agency_id' => $this->sfax->id, 'vehicle_category_id' => $category->id, 'plate_number' => '231 TU 1407', 'brand' => 'Hyundai', 'model' => 'Tucson', 'acquired_on' => '2024-01-01']);
    $this->sousseVehicle = Vehicle::factory()->create(['agency_id' => $this->sousse->id, 'vehicle_category_id' => $category->id, 'plate_number' => '219 TU 7720', 'brand' => 'VW', 'model' => 'Golf', 'acquired_on' => '2024-01-01']);

    DB::table(MonthlyVehicleKpis::TABLE)->delete();
    foreach ([[$this->sfaxVehicle, '3000.000', 21], [$this->sousseVehicle, '800.000', 9]] as [$vehicle, $revenue, $days]) {
        DB::table(MonthlyVehicleKpis::TABLE)->insert([
            'vehicle_id' => $vehicle->id, 'agency_id' => $vehicle->agency_id, 'vehicle_category_id' => $vehicle->vehicle_category_id,
            'month' => '2026-11-01', 'is_dirty' => false, 'computed_at' => '2026-12-06 02:30:00',
            'revenue_excl_tax' => $revenue, 'rented_days' => $days, 'available_days' => 30, 'contracts_count' => 2,
        ]);
    }

    $this->auditEntry = activity('security')->event('login')->log('Connexion');
});

afterEach(fn () => CarbonImmutable::setTestNow());

/**
 * Code HTTP attendu pour chaque écran : super admin, admin, agent de Sfax.
 *
 * @return array<string, array{callable(): string, int, int, int}>
 */
function phase9Screens(): array
{
    return [
        'statistiques, premier onglet autorisé' => [fn () => StatisticsPage::getUrl(), 200, 200, 200],
        'onglet Rentabilité' => [fn () => StatisticsPage::getUrl(['tab' => 'rentabilite']), 200, 200, 403],
        'onglet Activité et agences' => [fn () => StatisticsPage::getUrl(['tab' => 'activite']), 200, 200, 200],
        'onglet Charges et leasing' => [fn () => StatisticsPage::getUrl(['tab' => 'charges']), 200, 200, 403],
        'onglet Clients et risques' => [fn () => StatisticsPage::getUrl(['tab' => 'clients']), 200, 200, 403],
        'onglet inconnu' => [fn () => StatisticsPage::getUrl(['tab' => 'inconnu']), 403, 403, 403],
        'rentabilité d\'un véhicule de Sousse (scénario 21)' => [fn () => StatisticsPage::getUrl(['tab' => 'rentabilite', 'vehicle' => test()->sousseVehicle->id]), 200, 200, 403],
        'tableau de bord' => [fn () => Dashboard::getUrl(), 200, 200, 200],
        'réglages des statistiques' => [fn () => StatisticsSettingsPage::getUrl(), 200, 403, 403],
        'numérotation des factures' => [fn () => NumberingSettingsPage::getUrl(), 200, 403, 403],
        'conservation des journaux' => [fn () => LogRetentionSettingsPage::getUrl(), 200, 403, 403],
        'espace de stockage' => [fn () => StorageSettingsPage::getUrl(), 200, 403, 403],
        'utilisateurs' => [fn () => UserResource::getUrl('index'), 200, 403, 403],
        'fiche d\'un utilisateur' => [fn () => UserResource::getUrl('edit', ['record' => test()->users['agent de Sfax']]), 200, 403, 403],
        'nouvel utilisateur' => [fn () => UserResource::getUrl('create'), 200, 403, 403],
        // Q107 : le journal d'audit reste au super admin seul tant que l'AS n'est pas validé.
        'journal d\'audit' => [fn () => ActivityLogResource::getUrl('index'), 200, 403, 403],
        'détail d\'une entrée du journal' => [fn () => ActivityLogResource::getUrl('view', ['record' => test()->auditEntry]), 200, 403, 403],
    ];
}

it('applique la matrice des écrans de la phase 9 à chaque profil', function (string $profile, int $column) {
    $this->actingAs($this->users[$profile]);
    $failures = [];

    foreach (phase9Screens() as $screen => $expected) {
        $status = $this->get($expected[0]())->baseResponse->getStatusCode();

        if ($status !== $expected[$column]) {
            $failures[] = "{$screen} : {$status} au lieu de {$expected[$column]}";
        }
    }

    expect($failures)->toBe([]);
})->with([
    'super admin' => ['super admin', 1],
    'admin' => ['admin', 2],
    'agent de Sfax' => ['agent de Sfax', 3],
]);

it('tire les capacités de la phase 9 des permissions réellement attribuées (D83, D90, D92)', function (string $profile, array $granted) {
    $user = $this->users[$profile];
    $permissions = [
        Permission::StatisticsView, Permission::StatisticsAgency, Permission::StatisticsExport,
        Permission::StatisticsExportCustomers, Permission::SettingsManage, Permission::UsersManage, Permission::AuditView,
    ];

    $actual = [];
    foreach ($permissions as $permission) {
        $actual[$permission->value] = $user->can($permission->value);
    }

    expect(array_keys(array_filter($actual)))->toBe($granted);
})->with([
    'super admin' => ['super admin', ['statistics.view', 'statistics.agency', 'statistics.export', 'statistics.export_customers', 'settings.manage', 'users.manage', 'audit.view']],
    'admin' => ['admin', ['statistics.view', 'statistics.agency', 'statistics.export']],
    'agent de Sfax' => ['agent de Sfax', ['statistics.agency']],
]);

it('ouvre la rentabilité d\'un véhicule de l\'une ou l\'autre agence au siège (scénario 21)', function (string $profile) {
    $this->actingAs($this->users[$profile])
        ->get(StatisticsPage::getUrl(['tab' => 'rentabilite', 'vehicle' => $this->sousseVehicle->id, 'period' => 'm:2026-11']))
        ->assertOk()
        ->assertSee('219 TU 7720')
        // Indicateurs du seul véhicule filtré : 800,000 DT, pas le total des deux agences.
        ->assertSee('800,000 DT')
        ->assertDontSee("3\u{202F}800,000 DT");
})->with(['super admin', 'admin']);

it('limite l\'agent de Sfax à l\'activité de son agence, même avec l\'agence ou le véhicule de Sousse dans l\'adresse', function () {
    $this->actingAs($this->users['agent de Sfax']);

    $this->get(StatisticsPage::getUrl(['tab' => 'activite', 'agency' => $this->sousse->id, 'vehicle' => $this->sousseVehicle->id, 'period' => 'm:2026-11']))
        ->assertOk()
        ->assertSee('Sfax')
        ->assertDontSee('Sousse')
        ->assertDontSee('219 TU 7720')
        ->assertDontSee('Exporter en Excel');

    Livewire::withQueryParams(['agency' => $this->sousse->id, 'vehicle' => $this->sousseVehicle->id])
        ->test(StatisticsPage::class)
        ->assertSet('agency', null)
        ->assertSet('vehicle', null)
        ->assertSet('tab', 'activite');
});

it('refuse à l\'agent les requêtes Livewire rejouées : onglet, recalcul, export', function () {
    Queue::fake();
    $this->actingAs($this->users['agent de Sfax']);

    Livewire::test(StatisticsPage::class)->set('tab', 'clients')->assertForbidden();

    Livewire::test(StatisticsPage::class)
        ->call('recompute')
        ->assertNotified();
    Queue::assertNotPushed(RecomputeKpiMonth::class);

    $page = Livewire::test(StatisticsPage::class)
        ->assertActionHidden(TestAction::make('export'))
        ->assertActionHidden(TestAction::make('exportTopCustomers'));
    // Requête rejouée sans passer par le bouton absent (une action sans confirmation s'exécute
    // dès son montage) : Filament refuse de monter l'action.
    $page->call('mountAction', 'export')->assertNoFileDownloaded();

    // Contrôle : la même requête de l'admin envoie le fichier.
    $this->actingAs($this->users['admin']);
    Livewire::test(StatisticsPage::class)->call('mountAction', 'export')->assertFileDownloaded();

    // Contrôle : la même demande du siège met bien le recalcul en file.
    $this->actingAs($this->users['admin']);
    Livewire::test(StatisticsPage::class)->call('recompute');
    Queue::assertPushed(RecomputeKpiMonth::class);
});

it('refuse à l\'admin l\'export nominatif des meilleurs clients, même rejoué', function () {
    $this->actingAs($this->users['admin']);

    $page = Livewire::withQueryParams(['tab' => 'clients'])->test(StatisticsPage::class)
        ->assertActionHidden(TestAction::make('exportTopCustomers'));
    $page->call('mountAction', 'exportTopCustomers')->call('callMountedAction')->assertNoFileDownloaded();

    expect(Activity::query()->where('event', 'like', '%export%')->exists())->toBeFalse();

    // Contrôle : la même requête du super admin envoie le fichier.
    $this->actingAs($this->users['super admin']);
    Livewire::withQueryParams(['tab' => 'clients'])->test(StatisticsPage::class)
        ->call('mountAction', 'exportTopCustomers')->call('callMountedAction')->assertFileDownloaded();
});

it('exige une session pour les appareils de push et ne retire que ceux de l\'utilisateur', function () {
    auth()->logout();
    $this->postJson(route('filament.admin.push.subscribe'), [])->assertUnauthorized();
    $this->deleteJson(route('filament.admin.push.unsubscribe'), [])->assertUnauthorized();
    $this->postJson(route('filament.admin.push.test'))->assertUnauthorized();

    $endpoint = 'https://fcm.googleapis.com/fcm/send/appareil-du-siege';
    $this->users['admin']->updatePushSubscription($endpoint, 'cle-publique', 'cle-auth', 'aes128gcm');

    $this->actingAs($this->users['agent de Sfax'])
        ->deleteJson(route('filament.admin.push.unsubscribe'), ['endpoint' => $endpoint])
        ->assertOk();

    expect($this->users['admin']->pushSubscriptions()->count())->toBe(1);
});
