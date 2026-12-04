<?php

use App\Domain\Availability\Actions\SaveReservation;
use App\Domain\Setup\Actions\SaveRatePlan;
use App\Domain\Setup\Actions\SaveSeason;
use App\Enums\ApprovalStatus;
use App\Filament\Pages\Dashboard;
use App\Filament\Widgets\ApprovalQueue;
use App\Models\Agency;
use App\Models\ApprovalRequest;
use App\Models\Customer;
use App\Models\Vehicle;
use App\Models\VehicleCategory;
use App\Models\VehicleDocument;
use App\Support\Authorization\Role;
use Carbon\CarbonImmutable;
use Filament\Actions\Testing\TestAction;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;

uses(RefreshDatabase::class);

/*
 * Lot UI-4c : file d'approbations du tableau de bord du super admin (BO-Dashboard-SA, J-09).
 * Demande ouverte par le domaine (remise au-delà du seuil à la réservation, RG-10).
 */

beforeEach(function () {
    customersFoundByAllUsers();

    CarbonImmutable::setTestNow('2027-03-01 08:00');

    $this->superAdmin = withTwoFactor(userWithProfile(Role::SuperAdmin));
    $this->admin = withTwoFactor(userWithProfile(Role::Admin));
    $sousse = Agency::factory()->create(['code' => 'SOU', 'name' => 'Sousse']);
    $agent = userWithProfile(Role::AgencyUser, ['agency_id' => $sousse->id]);
    $category = VehicleCategory::factory()->create(['code' => 'CIT', 'name' => 'Citadine']);
    $season = app(SaveSeason::class)->handle(null, ['name' => 'Année 2027', 'starts_on' => '2027-01-01', 'ends_on' => '2027-12-31'], $this->admin);
    app(SaveRatePlan::class)->handle(null, [
        'vehicle_category_id' => $category->id, 'season_id' => $season->id, 'agency_id' => null,
        'valid_from' => '2027-01-01', 'valid_to' => null, 'is_active' => true,
        'lines' => [['min_days' => 1, 'max_days' => null, 'daily_amount' => '100,000']],
    ], $this->admin);
    $vehicle = Vehicle::factory()->create(['agency_id' => $sousse->id, 'vehicle_category_id' => $category->id])->refresh();
    foreach (['insurance', 'technical_inspection'] as $type) {
        VehicleDocument::query()->create(['vehicle_id' => $vehicle->id, 'type' => $type, 'valid_from' => '2027-01-01', 'valid_until' => '2027-12-31']);
    }
    $customer = Customer::factory()->create(['origin_agency_id' => $sousse->id]);

    app(SaveReservation::class)->handle(null, [
        'customer_id' => $customer->id, 'agency_id' => $sousse->id, 'vehicle_category_id' => $category->id,
        'vehicle_id' => $vehicle->id, 'starts_at' => '2027-03-10 09:00', 'ends_at' => '2027-03-13 09:00',
        'discount_amount' => '30,000', 'discount_reason' => 'Client fidèle, troisième location',
    ], $agent);
    $this->request = ApprovalRequest::query()->sole();
});

afterEach(fn () => CarbonImmutable::setTestNow());

it('montre la demande au super admin, avec le type, l’agence, le motif et le montant', function (): void {
    $this->actingAs($this->superAdmin)->get(Dashboard::getUrl())
        ->assertOk()
        ->assertSee('1 ')
        ->assertSee('demande attend votre approbation')
        ->assertSee('Remise')
        ->assertSee('Agence de Sousse')
        ->assertSee('Client fidèle, troisième location')
        ->assertSee('30,000 DT')
        ->assertSee('Refuser')
        ->assertSee('Approuver');
});

it('ne montre pas la file à l’admin du siège', function (): void {
    $this->actingAs($this->admin)->get(Dashboard::getUrl())
        ->assertOk()
        ->assertDontSee('demande attend votre approbation');
});

it('approuve depuis le tableau de bord par l’action du domaine', function (): void {
    $this->actingAs($this->superAdmin);

    Livewire::test(ApprovalQueue::class)
        ->callAction(TestAction::make('approve')->arguments(['request' => $this->request->id]), ['comment' => null])
        ->assertNotified('Remise approuvée');

    expect($this->request->refresh()->status)->toBe(ApprovalStatus::Approved);
});

it('exige un motif pour refuser', function (): void {
    $this->actingAs($this->superAdmin);

    Livewire::test(ApprovalQueue::class)
        ->callAction(TestAction::make('reject')->arguments(['request' => $this->request->id]), ['comment' => ''])
        ->assertHasActionErrors(['comment' => 'required']);

    expect($this->request->refresh()->status)->toBe(ApprovalStatus::Pending);

    Livewire::test(ApprovalQueue::class)
        ->callAction(TestAction::make('reject')->arguments(['request' => $this->request->id]), ['comment' => 'Remise trop élevée'])
        ->assertNotified('Remise refusée');

    expect($this->request->refresh()->status)->toBe(ApprovalStatus::Rejected);
});
