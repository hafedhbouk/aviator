<?php

use App\Domain\Setup\Actions\UpdateSettings;
use App\Domain\Setup\Exceptions\SetupException;
use App\Filament\Pages\Settings\LogRetentionSettingsPage;
use App\Filament\Pages\Settings\StatisticsSettingsPage;
use App\Models\Agency;
use App\Models\ClosingCheckAcknowledgement;
use App\Models\ExportPeriod;
use App\Models\KpiMonthlyVehicle;
use App\Models\NotificationPreference;
use App\Models\Vehicle;
use App\Models\VehicleCategory;
use App\Settings\LogRetentionSettings;
use App\Settings\StatisticsSettings;
use App\Support\Authorization\Permission;
use App\Support\Authorization\Role;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Spatie\Activitylog\Models\Activity;

uses(RefreshDatabase::class);

/*
 * Phase 9, lot L1 : tables, réglages et permissions (D79, D83, D87, D89, D91). Les calculs
 * des indicateurs sont testés avec leurs lots (L2 à L6).
 */

beforeEach(function () {
    $this->sfax = Agency::factory()->create(['code' => 'SFX', 'name' => 'Sfax']);
    $this->sousse = Agency::factory()->create(['code' => 'SOU', 'name' => 'Sousse']);
    $this->superAdmin = userWithProfile(Role::SuperAdmin);
    $this->admin = userWithProfile(Role::Admin);
    $this->agentSfax = userWithProfile(Role::AgencyUser, ['agency_id' => $this->sfax->id]);

    $category = VehicleCategory::factory()->create();
    $this->sfaxVehicle = Vehicle::factory()->create(['agency_id' => $this->sfax->id, 'current_agency_id' => $this->sfax->id, 'vehicle_category_id' => $category->id]);
    $this->sousseVehicle = Vehicle::factory()->create(['agency_id' => $this->sousse->id, 'current_agency_id' => $this->sousse->id, 'vehicle_category_id' => $category->id]);

    // La création d'un véhicule marque son mois en cours à calculer (lot L2) : table vide ici.
    KpiMonthlyVehicle::query()->withoutGlobalScopes()->delete();
});

function p9Kpi(Vehicle $vehicle, string $month, array $values = []): KpiMonthlyVehicle
{
    return KpiMonthlyVehicle::query()->create([
        'vehicle_id' => $vehicle->id, 'agency_id' => $vehicle->agency_id, 'vehicle_category_id' => $vehicle->vehicle_category_id,
        'month' => $month, ...$values,
    ]);
}

it('garde une seule ligne d\'agrégat par véhicule et par mois', function () {
    p9Kpi($this->sfaxVehicle, '2027-03-01');

    expect(fn () => p9Kpi($this->sfaxVehicle, '2027-03-01'))->toThrow(QueryException::class);
    expect(p9Kpi($this->sfaxVehicle, '2027-04-01')->refresh()->is_dirty)->toBeTrue();
});

it('additionne les charges réelles et estimées d\'une ligne, en millimes exacts', function () {
    $row = p9Kpi($this->sfaxVehicle, '2027-03-01', [
        'revenue_excl_tax' => '1500.000', 'charge_leasing' => '650.250', 'charge_repair' => '120.125',
        'charge_insurance' => '80.000', 'charge_initial_payment' => '100.001', 'charge_purchase' => '0.004',
    ])->refresh();

    expect($row->totalCharges()->toDecimalString())->toBe('950.380')
        ->and($row->revenue_excl_tax->toDecimalString())->toBe('1500.000');
});

it('limite l\'agrégat à son agence pour un utilisateur d\'agence', function () {
    p9Kpi($this->sfaxVehicle, '2027-03-01');
    p9Kpi($this->sousseVehicle, '2027-03-01');

    $this->actingAs($this->agentSfax);
    expect(KpiMonthlyVehicle::query()->pluck('vehicle_id')->all())->toBe([$this->sfaxVehicle->id]);

    $this->actingAs($this->admin);
    expect(KpiMonthlyVehicle::query()->count())->toBe(2);
});

it('garde une préférence par utilisateur et par type, et une vérification par contrôle et par mois', function () {
    NotificationPreference::query()->create(['user_id' => $this->agentSfax->id, 'type' => 'late_return', 'enabled' => false]);
    expect(fn () => NotificationPreference::query()->create(['user_id' => $this->agentSfax->id, 'type' => 'late_return', 'enabled' => true]))
        ->toThrow(QueryException::class);

    $period = ExportPeriod::query()->create(['month' => '2027-03-01', 'status' => 'exported']);
    $ack = ['export_period_id' => $period->id, 'check' => 'unpaid_invoices', 'acknowledged_by' => $this->admin->id, 'acknowledged_at' => '2027-04-02 10:00'];
    ClosingCheckAcknowledgement::query()->create($ack);
    expect(fn () => ClosingCheckAcknowledgement::query()->create($ack))->toThrow(QueryException::class);
});

it('pose les valeurs par défaut de Q19, Q58, Q62, Q77 et Q137', function () {
    $stats = app(StatisticsSettings::class);
    $retention = app(LogRetentionSettings::class);

    expect($stats->spread_annual_costs)->toBeTrue()
        ->and($stats->default_holding_months)->toBe(48)
        ->and($stats->repair_alert_threshold)->toBeNull()
        // Seuils de renouvellement vides en phase 9 (Q62), valeurs de Q137 depuis le lot E8.
        ->and($stats->renewal_age_months)->toBe(60)
        ->and($stats->renewal_mileage)->toBe(100000)
        ->and($retention->audit_months)->toBeNull()
        ->and($retention->security_months)->toBeNull()
        ->and($retention->customer_access_months)->toBeNull();
});

it('enregistre les seuils des statistiques depuis la page, montant sans float, et journalise', function () {
    $this->actingAs(withTwoFactor($this->superAdmin));

    Livewire::test(StatisticsSettingsPage::class)
        ->set('data.repair_alert_threshold', '1 500,5')
        ->set('data.renewal_mileage', 150000)
        ->call('save')
        ->assertHasNoErrors();

    expect(app(StatisticsSettings::class)->repair_alert_threshold)->toBe('1500.500')
        ->and(app(StatisticsSettings::class)->renewal_mileage)->toBe(150000);

    $entry = Activity::query()->where('event', 'settings_updated')->latest('id')->first();
    expect($entry->properties['group'])->toBe('stats')
        ->and(array_keys($entry->properties['attributes']))->toBe(['repair_alert_threshold', 'renewal_mileage']);
});

it('refuse une durée de conservation du journal d\'audit inférieure à un an', function () {
    $this->actingAs(withTwoFactor($this->superAdmin));

    Livewire::test(LogRetentionSettingsPage::class)
        ->set('data.audit_months', 6)
        ->call('save')
        ->assertHasErrors(['data.audit_months']);

    expect(app(LogRetentionSettings::class)->audit_months)->toBeNull();

    expect(fn () => app(UpdateSettings::class)->handle(app(LogRetentionSettings::class), ['security_months' => 12], $this->admin))
        ->toThrow(SetupException::class);
});

it('accorde les permissions des statistiques selon D83', function (Role $role, array $granted) {
    $user = match ($role) {
        Role::SuperAdmin => $this->superAdmin,
        Role::Admin => $this->admin,
        Role::AgencyUser => $this->agentSfax,
    };

    $statistics = [Permission::StatisticsView, Permission::StatisticsAgency, Permission::StatisticsExport, Permission::StatisticsExportCustomers];

    foreach ($statistics as $permission) {
        expect($user->can($permission->value))->toBe(in_array($permission, $granted, true), "{$role->value} : {$permission->value}");
    }
})->with([
    'super admin' => [Role::SuperAdmin, [Permission::StatisticsView, Permission::StatisticsAgency, Permission::StatisticsExport, Permission::StatisticsExportCustomers]],
    'admin du siège' => [Role::Admin, [Permission::StatisticsView, Permission::StatisticsAgency, Permission::StatisticsExport]],
    'utilisateur d\'agence' => [Role::AgencyUser, [Permission::StatisticsAgency]],
]);
