<?php

use App\Domain\Fleet\Alerts\DueDateAlerts;
use App\Domain\Maintenance\Actions\CompleteMaintenanceOrder;
use App\Domain\Maintenance\Actions\PlanMaintenanceOrder;
use App\Domain\Maintenance\Actions\RescheduleMaintenanceOrder;
use App\Domain\Maintenance\Actions\SaveMaintenancePlan;
use App\Domain\Maintenance\Actions\StartMaintenanceOrder;
use App\Domain\Maintenance\Exceptions\MaintenanceException;
use App\Domain\Maintenance\PreventiveSchedule;
use App\Enums\MaintenancePlanState;
use App\Filament\Resources\MaintenanceOrders\Pages\CreateMaintenanceOrder;
use App\Filament\Resources\Vehicles\Pages\ViewVehicle;
use App\Filament\Resources\Vehicles\RelationManagers\MaintenancePlansRelationManager;
use App\Models\Agency;
use App\Models\MaintenanceOrder;
use App\Models\MaintenancePlan;
use App\Models\SentAlert;
use App\Models\User;
use App\Models\Vehicle;
use App\Models\VehicleCategory;
use App\Settings\NotificationSettings;
use App\Support\Authorization\Role;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;

uses(RefreshDatabase::class);

/*
 * Phase 8, lot L3 : entretiens préventifs (G-01, D77). Échéance en km et/ou en date
 * depuis le dernier entretien, « en retard » dès l'une dépassée, intervention liée au
 * plan, plan relancé à la fin, alerte `maintenance_due` (en retard seulement, Q62).
 */

beforeEach(function () {
    customersFoundByAllUsers();
    CarbonImmutable::setTestNow('2027-03-01 08:00');

    $this->admin = withTwoFactor(userWithProfile(Role::Admin));
    $this->sfax = Agency::factory()->create(['code' => 'SFX', 'name' => 'Sfax']);
    $this->sousse = Agency::factory()->create(['code' => 'SOU', 'name' => 'Sousse']);
    $this->agentSfax = userWithProfile(Role::AgencyUser, ['agency_id' => $this->sfax->id]);
    $this->agentSousse = userWithProfile(Role::AgencyUser, ['agency_id' => $this->sousse->id]);
    $this->vehicle = Vehicle::factory()->create([
        'agency_id' => $this->sfax->id, 'vehicle_category_id' => VehicleCategory::factory()->create()->id, 'mileage' => 50_000,
    ])->refresh();
});

afterEach(fn () => CarbonImmutable::setTestNow());

function preventivePlan(array $data = []): MaintenancePlan
{
    return app(SaveMaintenancePlan::class)->handle(test()->vehicle, null, $data + [
        'label' => 'Vidange et filtres', 'interval_km' => 10_000, 'interval_months' => 12,
        'last_done_on' => '2026-06-15', 'last_done_mileage' => 45_000,
    ], test()->admin);
}

function setMileage(Vehicle $vehicle, int $mileage): void
{
    $vehicle->forceFill(['mileage' => $mileage])->saveQuietly();
}

function preventiveOrder(MaintenancePlan $plan): MaintenanceOrder
{
    return app(PlanMaintenanceOrder::class)->handle([
        'vehicle_id' => $plan->vehicle_id, 'type' => 'preventive', 'maintenance_plan_id' => $plan->id,
        'planned_start_at' => '2027-03-02 08:00', 'planned_end_at' => '2027-03-02 18:00', 'description' => 'Vidange et filtres',
    ], test()->admin)->order;
}

function maintenanceAlertSettings(bool $enabled = true, ?int $days = 0): void
{
    $settings = app(NotificationSettings::class);
    $alerts = $settings->alerts;
    $alerts['maintenance_due'] = ['enabled' => $enabled, 'days_before' => $days, 'recipients' => ['admin', 'agency_user']];
    $settings->alerts = $alerts;
    $settings->save();
}

function maintenanceNotificationsOf(User $user): array
{
    return DB::table('notifications')->where('notifiable_id', $user->id)->pluck('data')
        ->map(fn (string $data) => json_decode($data, true))->all();
}

it('computes the due mileage and date from the last service, with the gap to each', function () {
    $due = app(PreventiveSchedule::class)->for(preventivePlan(), $this->vehicle->refresh());

    expect($due->dueMileage)->toBe(55_000)
        ->and($due->dueOn?->toDateString())->toBe('2027-06-15')
        ->and($due->kmLeft)->toBe(5_000)
        ->and($due->daysLeft)->toBe(106)
        ->and($due->state())->toBe(MaintenancePlanState::Scheduled)
        ->and($due->dueLabel())->toBe("55\u{202F}000 km · 15/06/2027")
        ->and($due->gapLabel())->toBe("dans 5\u{202F}000 km · dans 106 j");
});

it('marks the plan overdue as soon as either the mileage or the date is passed, not on the due point itself', function () {
    $plan = preventivePlan();
    $schedule = app(PreventiveSchedule::class);

    setMileage($this->vehicle, 55_300);
    $byKm = $schedule->for($plan, $this->vehicle);
    expect($byKm->isOverdue())->toBeTrue()->and($byKm->gapLabel())->toBe('dépassée de 300 km · dans 106 j');

    setMileage($this->vehicle, 51_000);
    $byDate = $schedule->for($plan, $this->vehicle, CarbonImmutable::parse('2027-06-20'));
    expect($byDate->isOverdue())->toBeTrue()->and($byDate->state())->toBe(MaintenancePlanState::Overdue)
        ->and($byDate->gapLabel())->toBe("dans 4\u{202F}000 km · dépassée de 5 j");

    // À l'échéance exacte (kilomètre ou jour), le plan est à faire, pas encore en retard.
    $onDay = $schedule->for($plan, $this->vehicle, CarbonImmutable::parse('2027-06-15'));
    expect($onDay->isOverdue())->toBeFalse()->and($onDay->gapLabel())->toBe("dans 4\u{202F}000 km · aujourd'hui");

    setMileage($this->vehicle, 55_000);
    $atKm = $schedule->for($plan, $this->vehicle);
    expect($atKm->isOverdue())->toBeFalse()->and($atKm->gapLabel())->toBe('kilométrage atteint · dans 106 j');

    $plan->update(['active' => false]);
    expect($schedule->for($plan, $this->vehicle, CarbonImmutable::parse('2027-06-20'))->state())->toBe(MaintenancePlanState::Inactive);
});

it('handles a plan by mileage only and a plan by date only', function () {
    $schedule = app(PreventiveSchedule::class);
    $byKm = preventivePlan(['label' => 'Pneus', 'interval_months' => null, 'last_done_on' => null]);
    $byDate = preventivePlan(['label' => 'Climatisation', 'interval_km' => null, 'last_done_mileage' => null, 'last_done_on' => '2025-02-20']);

    expect($schedule->for($byKm, $this->vehicle)->dueOn)->toBeNull()
        ->and($schedule->for($byKm, $this->vehicle)->kmLeft)->toBe(5_000)
        ->and($schedule->for($byDate, $this->vehicle)->dueMileage)->toBeNull()
        ->and($schedule->for($byDate, $this->vehicle)->dueOn?->toDateString())->toBe('2026-02-20')
        ->and($schedule->for($byDate, $this->vehicle)->isOverdue())->toBeTrue();
});

it('requires an interval and the matching last service, and the head office profile', function () {
    expect(fn () => preventivePlan(['interval_km' => null, 'interval_months' => null]))->toThrow(ValidationException::class)
        ->and(fn () => preventivePlan(['last_done_mileage' => null]))->toThrow(ValidationException::class)
        ->and(fn () => preventivePlan(['last_done_on' => null]))->toThrow(ValidationException::class)
        ->and(fn () => preventivePlan(['last_done_mileage' => 60_000]))->toThrow(ValidationException::class)
        ->and(fn () => preventivePlan(['last_done_on' => '2027-03-05']))->toThrow(ValidationException::class);

    expect(fn () => app(SaveMaintenancePlan::class)->handle($this->vehicle, null, [
        'label' => 'Vidange', 'interval_km' => 10_000, 'last_done_mileage' => 45_000,
    ], $this->agentSfax))->toThrow(MaintenanceException::class);

    expect(MaintenancePlan::query()->count())->toBe(0);
});

it('links one open order per plan, of preventive type, on the plan vehicle', function () {
    $plan = preventivePlan();
    $order = preventiveOrder($plan);
    expect($order->maintenance_plan_id)->toBe($plan->id);

    expect(fn () => preventiveOrder($plan))->toThrow(MaintenanceException::class, $order->number);

    $other = Vehicle::factory()->create(['agency_id' => $this->sfax->id, 'vehicle_category_id' => $this->vehicle->vehicle_category_id]);
    expect(fn () => app(PlanMaintenanceOrder::class)->handle([
        'vehicle_id' => $other->id, 'type' => 'preventive', 'maintenance_plan_id' => $plan->id,
        'planned_start_at' => '2027-03-05 08:00', 'planned_end_at' => '2027-03-05 18:00', 'description' => 'Plan d\'un autre véhicule',
    ], $this->admin))->toThrow(MaintenanceException::class);

    expect(fn () => app(RescheduleMaintenanceOrder::class)->handle($order, [
        'type' => 'repair', 'planned_start_at' => '2027-03-02 08:00', 'planned_end_at' => '2027-03-02 18:00', 'description' => 'Changement de type',
    ], $this->admin))->toThrow(MaintenanceException::class);
});

it('restarts the plan from the completed preventive order', function () {
    $plan = preventivePlan();
    $order = preventiveOrder($plan);
    app(StartMaintenanceOrder::class)->handle($order, $this->admin);
    CarbonImmutable::setTestNow('2027-03-02 17:00');

    app(CompleteMaintenanceOrder::class)->handle($order->refresh(), ['without_cost' => true, 'ended_mileage' => 50_040], $this->admin);

    $plan->refresh();
    $due = app(PreventiveSchedule::class)->for($plan, $this->vehicle->refresh());
    expect($plan->last_done_on?->toDateString())->toBe('2027-03-02')
        ->and($plan->last_done_mileage)->toBe(50_040)
        ->and($due->dueMileage)->toBe(60_040)
        ->and($due->dueOn?->toDateString())->toBe('2028-03-02');

    // Le plan accepte une nouvelle intervention une fois la précédente close.
    expect(preventiveOrder($plan)->maintenance_plan_id)->toBe($plan->id);
});

it('alerts once per due date for an overdue plan, to the vehicle agency, without customer data', function () {
    preventivePlan();
    setMileage($this->vehicle, 55_300);
    maintenanceAlertSettings();
    $alerts = app(DueDateAlerts::class);

    expect($alerts->run(CarbonImmutable::parse('2027-03-01')))->toBe(1)
        ->and($alerts->run(CarbonImmutable::parse('2027-03-02')))->toBe(0)
        ->and(SentAlert::query()->where('event', 'maintenance_due')->count())->toBe(1);

    [$notification] = maintenanceNotificationsOf($this->agentSfax);
    expect($notification['title'])->toBe('Entretien en retard : Vidange et filtres')
        ->and($notification['body'])->toContain($this->vehicle->plate_number)->toContain('dépassée de 300 km')
        ->and(maintenanceNotificationsOf($this->admin))->toHaveCount(1)
        ->and(maintenanceNotificationsOf($this->agentSousse))->toBe([]);
});

it('sends no maintenance alert before the due date, nor when the alert is off (Q62, Q90)', function () {
    preventivePlan();

    maintenanceAlertSettings();
    expect(app(DueDateAlerts::class)->run(CarbonImmutable::parse('2027-06-10')))->toBe(0);

    maintenanceAlertSettings(enabled: false);
    expect(app(DueDateAlerts::class)->run(CarbonImmutable::parse('2027-06-20')))->toBe(0);

    maintenanceAlertSettings(days: null);
    expect(app(DueDateAlerts::class)->run(CarbonImmutable::parse('2027-06-20')))->toBe(0);

    maintenanceAlertSettings();
    expect(app(DueDateAlerts::class)->run(CarbonImmutable::parse('2027-06-20')))->toBe(1);
});

it('shows the plans on the vehicle page, writable by the head office only', function () {
    $plan = preventivePlan();
    setMileage($this->vehicle, 55_300);

    $this->actingAs($this->agentSfax);
    Livewire::test(MaintenancePlansRelationManager::class, ['ownerRecord' => $this->vehicle, 'pageClass' => ViewVehicle::class])
        ->assertCanSeeTableRecords([$plan])
        ->assertSee('En retard')
        ->assertSee('dépassée de 300 km')
        ->assertTableActionHidden('create')
        ->assertTableActionHidden('edit', $plan)
        ->assertTableActionVisible('schedule', $plan);

    $this->actingAs($this->admin);
    Livewire::test(MaintenancePlansRelationManager::class, ['ownerRecord' => $this->vehicle, 'pageClass' => ViewVehicle::class])
        ->callTableAction('create', data: ['label' => 'Courroie de distribution', 'interval_km' => 60_000, 'last_done_mileage' => 0, 'interval_months' => null, 'last_done_on' => null, 'active' => true])
        ->assertHasNoTableActionErrors();

    expect(MaintenancePlan::query()->where('label', 'Courroie de distribution')->exists())->toBeTrue();
});

it('opens the create screen from a due plan, prefilled and linked', function () {
    $plan = preventivePlan();
    $this->actingAs($this->agentSfax);

    Livewire::withQueryParams(['plan' => $plan->id])
        ->test(CreateMaintenanceOrder::class)
        ->assertFormSet(['vehicle_id' => $this->vehicle->id, 'type' => 'preventive', 'maintenance_plan_id' => $plan->id, 'description' => 'Entretien préventif : Vidange et filtres'])
        ->call('create')
        ->assertHasNoFormErrors();

    expect(MaintenanceOrder::query()->sole()->maintenance_plan_id)->toBe($plan->id);

    // Plan d'un véhicule d'une autre agence : rien n'est prérempli.
    $this->actingAs($this->agentSousse);
    Livewire::withQueryParams(['plan' => $plan->id])
        ->test(CreateMaintenanceOrder::class)
        ->assertFormSet(['vehicle_id' => null, 'maintenance_plan_id' => null]);
});
