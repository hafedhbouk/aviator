<?php

use App\Domain\Maintenance\Actions\DeclareIncident;
use App\Domain\Maintenance\Actions\PlanMaintenanceOrder;
use App\Domain\Maintenance\Actions\SaveMaintenancePlan;
use App\Domain\Maintenance\Actions\StartMaintenanceOrder;
use App\Domain\Maintenance\PreventiveSchedule;
use App\Filament\Resources\MaintenanceOrders\MaintenanceOrderResource;
use App\Filament\Resources\MaintenanceOrders\Pages\ListMaintenanceOrders;
use App\Models\Agency;
use App\Models\Supplier;
use App\Models\Vehicle;
use App\Models\VehicleCategory;
use App\Support\Authorization\Role;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;

uses(RefreshDatabase::class);

/*
 * Phase 8, lot L5 : page « Maintenance et sinistres » (BO-Maintenance). Tuiles, véhicules
 * immobilisés, entretiens planifiés, interventions et sinistres par pastille, dans la
 * portée de l'utilisateur (RG-13).
 */

beforeEach(function () {
    customersFoundByAllUsers();
    CarbonImmutable::setTestNow('2027-03-10 10:00');

    $this->admin = withTwoFactor(userWithProfile(Role::Admin));
    $this->sfax = Agency::factory()->create(['code' => 'SFX', 'name' => 'Sfax']);
    $this->sousse = Agency::factory()->create(['code' => 'SOU', 'name' => 'Sousse']);
    $this->agentSfax = userWithProfile(Role::AgencyUser, ['agency_id' => $this->sfax->id]);
    $category = VehicleCategory::factory()->create();
    $this->garage = Supplier::query()->create(['type' => 'garage', 'name' => 'Garage Ennour', 'is_active' => true]);

    $this->kia = Vehicle::factory()->create(['agency_id' => $this->sfax->id, 'vehicle_category_id' => $category->id, 'brand' => 'Kia', 'model' => 'Sportage', 'mileage' => 40_000])->refresh();
    $this->logan = Vehicle::factory()->create(['agency_id' => $this->sousse->id, 'vehicle_category_id' => $category->id, 'brand' => 'Dacia', 'model' => 'Logan', 'mileage' => 66_900])->refresh();
    $this->golf = Vehicle::factory()->create(['agency_id' => $this->sfax->id, 'vehicle_category_id' => $category->id, 'brand' => 'VW', 'model' => 'Golf', 'mileage' => 58_740])->refresh();

    // Kia en réparation à Sfax ; Logan accidentée à Sousse.
    $order = app(PlanMaintenanceOrder::class)->handle([
        'vehicle_id' => $this->kia->id, 'type' => 'repair', 'supplier_id' => $this->garage->id,
        'planned_start_at' => '2027-03-08 08:00', 'planned_end_at' => '2027-03-12 18:00', 'description' => 'Embrayage à remplacer',
    ], $this->admin)->order;
    CarbonImmutable::setTestNow('2027-03-08 08:30');
    app(StartMaintenanceOrder::class)->handle($order, $this->admin);
    $this->order = $order->refresh();

    CarbonImmutable::setTestNow('2027-03-09 11:00');
    $this->incident = app(DeclareIncident::class)->handle([
        'vehicle_id' => $this->logan->id, 'occurred_at' => '2027-03-09 10:00', 'location' => 'Sousse',
        'description' => 'Choc avant sur un poteau, phare cassé.',
    ], $this->admin);
    CarbonImmutable::setTestNow('2027-03-10 10:00');

    // Plans : Logan en retard (Sousse), Golf bientôt dû par km, Kia loin.
    $save = app(SaveMaintenancePlan::class);
    $save->handle($this->logan, null, ['label' => 'Vidange', 'interval_km' => 10_000, 'last_done_mileage' => 54_600], $this->admin);
    $save->handle($this->golf, null, ['label' => 'Vidange', 'interval_km' => 10_000, 'last_done_mileage' => 50_000], $this->admin);
    $save->handle($this->kia, null, ['label' => 'Révision annuelle', 'interval_months' => 12, 'last_done_on' => '2027-01-10'], $this->admin);
});

afterEach(fn () => CarbonImmutable::setTestNow());

it('computes the soon threshold and the progress of a plan', function () {
    $schedule = app(PreventiveSchedule::class);
    $golf = $schedule->for($this->golf->maintenancePlans()->sole(), $this->golf);
    $kia = $schedule->for($this->kia->maintenancePlans()->sole(), $this->kia);

    expect($golf->isSoon())->toBeTrue()                       // 1 260 km restants ≤ 15 % de 10 000 (maquette)
        ->and($golf->progressPercent(CarbonImmutable::today()))->toBe(87)
        ->and($kia->isSoon())->toBeFalse()                    // échéance le 10/01/2028
        ->and($kia->progressPercent(CarbonImmutable::today()))->toBe(16);
});

it('shows the head office every agency: tiles, immobilised vehicles, plans and operations', function () {
    $this->actingAs($this->admin);

    Livewire::test(ListMaintenanceOrders::class)
        ->assertSee('2 agences · un véhicule en intervention n\'est pas réservable (G-03)')
        ->assertSeeInOrder(['2', 'Véhicules immobilisés', '1', 'Entretien en retard', '1', 'Entretiens sous 30 jours', '1', 'Sinistre ouvert'])
        ->assertSee('Réparation · Embrayage à remplacer · Garage Ennour')
        ->assertSee('retour prévu le 12/03/2027')
        ->assertSee("jusqu'à l'expertise")
        ->assertSeeInOrder(['Dacia Logan', 'Vidange', '! dépassée de 2', 'VW Golf'])
        ->assertSee($this->order->number)
        ->assertSee($this->incident->number);
});

it('filters operations by pill', function () {
    $this->actingAs($this->admin);
    $titles = fn ($test): array => array_map(fn (array $row): string => explode(' · ', $row['title'])[0], $test->instance()->operationRows());
    $page = Livewire::test(ListMaintenanceOrders::class);

    expect($titles($page))->toBe([$this->incident->number, $this->order->number])
        ->and($titles($page->call('setKind', 'incident')))->toBe([$this->incident->number])
        ->and($titles($page->call('setKind', 'maintenance')))->toBe([])
        ->and($titles($page->call('setKind', 'repair')))->toBe([$this->order->number]);

    $page->call('setKind', 'nimporte')->assertSet('kind', 'all');
});

it('limits the agency user to its own agency', function () {
    $this->actingAs($this->agentSfax);

    Livewire::test(ListMaintenanceOrders::class)
        ->assertSee('Agence de Sfax')
        ->assertSee($this->order->number)
        ->assertDontSee($this->incident->number)
        ->assertDontSee('Dacia Logan')
        ->assertSee('VW Golf');

    $this->get(MaintenanceOrderResource::getUrl('index'))->assertOk();
});
