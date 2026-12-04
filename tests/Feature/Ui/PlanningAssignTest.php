<?php

use App\Domain\Availability\Actions\SaveReservation;
use App\Domain\Setup\Actions\SaveRatePlan;
use App\Domain\Setup\Actions\SaveSeason;
use App\Enums\ReservationStatus;
use App\Filament\Pages\Planning;
use App\Models\Agency;
use App\Models\Customer;
use App\Models\Vehicle;
use App\Models\VehicleCategory;
use App\Models\VehicleDocument;
use App\Support\Authorization\Role;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;

uses(RefreshDatabase::class);

/*
 * Encart « à affecter » du planning (BO-Planning, C-05) : réservations confirmées sans
 * véhicule, affectation par l'action existante (AssignVehicle), portée par agence (RG-13).
 */

beforeEach(function () {
    customersFoundByAllUsers();

    CarbonImmutable::setTestNow('2027-03-01 08:00');
    $admin = withTwoFactor(userWithProfile(Role::Admin));
    $this->sfax = Agency::factory()->create(['code' => 'SFX', 'name' => 'Sfax']);
    $this->sousse = Agency::factory()->create(['code' => 'SOU', 'name' => 'Sousse']);
    $this->agentSfax = userWithProfile(Role::AgencyUser, ['agency_id' => $this->sfax->id]);
    $this->agentSousse = userWithProfile(Role::AgencyUser, ['agency_id' => $this->sousse->id]);
    $category = VehicleCategory::factory()->create(['code' => 'CIT', 'name' => 'Citadine', 'preparation_buffer_minutes' => 60]);
    $season = app(SaveSeason::class)->handle(null, ['name' => 'Année 2027', 'starts_on' => '2027-01-01', 'ends_on' => '2027-12-31'], $admin);
    app(SaveRatePlan::class)->handle(null, [
        'vehicle_category_id' => $category->id, 'season_id' => $season->id, 'agency_id' => null,
        'valid_from' => '2027-01-01', 'valid_to' => null, 'is_active' => true,
        'lines' => [['min_days' => 1, 'max_days' => null, 'daily_amount' => '100,000']],
    ], $admin);

    $this->vehicle = Vehicle::factory()->create(['agency_id' => $this->sfax->id, 'vehicle_category_id' => $category->id]);
    foreach (['insurance', 'technical_inspection'] as $type) {
        VehicleDocument::query()->create(['vehicle_id' => $this->vehicle->id, 'type' => $type, 'valid_from' => '2027-01-01', 'valid_until' => '2027-12-31']);
    }

    $customer = Customer::factory()->create(['origin_agency_id' => $this->sfax->id, 'first_name' => 'Amel', 'last_name' => 'Trabelsi']);
    $this->reservation = app(SaveReservation::class)->handle(null, [
        'customer_id' => $customer->id, 'agency_id' => $this->sfax->id, 'vehicle_category_id' => $category->id,
        'vehicle_id' => null, 'starts_at' => '2027-03-01 18:00', 'ends_at' => '2027-03-04 09:00',
    ], $this->agentSfax);
});

afterEach(fn () => CarbonImmutable::setTestNow());

it('liste la réservation sans véhicule avec son délai', function (): void {
    expect($this->reservation->status)->toBe(ReservationStatus::Confirmed);

    $this->actingAs($this->agentSfax)->get(Planning::getUrl())
        ->assertOk()
        ->assertSee('1 réservation par catégorie à affecter à un véhicule')
        ->assertSee($this->reservation->number)
        ->assertSee('Amel Trabelsi')
        ->assertSee('départ dans 10 h')
        ->assertSee('Affecter un véhicule');
});

it('affecte le véhicule proposé par l’action existante', function (): void {
    $this->actingAs($this->agentSfax);

    Livewire::test(Planning::class)
        ->mountAction('assign', ['reservation' => $this->reservation->id])
        ->assertActionDataSet(['vehicle_id' => $this->vehicle->id])
        ->callMountedAction()
        ->assertHasNoActionErrors()
        ->assertSet('revision', 1);

    expect($this->reservation->refresh()->vehicle_id)->toBe($this->vehicle->id);
});

it('ne montre pas la réservation d’une autre agence', function (): void {
    $this->actingAs($this->agentSousse)->get(Planning::getUrl())
        ->assertOk()
        ->assertDontSee($this->reservation->number)
        ->assertDontSee('à affecter à un véhicule');
});

it('affiche l’agenda et la vue Véhicules du smartphone', function (): void {
    $this->actingAs($this->agentSfax);

    Livewire::test(Planning::class)
        ->assertSee('Agenda')
        ->assertSee('Pour déplacer une réservation, ouvrez-la')
        ->assertSee($this->reservation->number)
        ->set('mobileView', 'vehicles')
        ->assertSee($this->vehicle->plate_number)
        ->assertSee('◆ Réservation');
});
