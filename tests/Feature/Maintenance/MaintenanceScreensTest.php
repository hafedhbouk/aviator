<?php

use App\Domain\Maintenance\Actions\PlanMaintenanceOrder;
use App\Domain\Maintenance\Actions\StartMaintenanceOrder;
use App\Enums\ContractStatus;
use App\Enums\MaintenanceOrderStatus;
use App\Enums\VehicleStatus;
use App\Filament\Resources\Contracts\Pages\ViewContract;
use App\Filament\Resources\MaintenanceOrders\MaintenanceOrderResource;
use App\Filament\Resources\MaintenanceOrders\Pages\CreateMaintenanceOrder;
use App\Filament\Resources\MaintenanceOrders\Pages\ViewMaintenanceOrder;
use App\Models\Agency;
use App\Models\Contract;
use App\Models\Customer;
use App\Models\Expense;
use App\Models\MaintenanceOrder;
use App\Models\Supplier;
use App\Models\Vehicle;
use App\Models\VehicleCategory;
use App\Models\VehicleStatusLog;
use App\Support\Authorization\Role;
use App\Support\Files\PrivateFiles;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;

uses(RefreshDatabase::class);

/*
 * Phase 8, lot L2 : écrans des interventions (BO-Intervention) et action « Ordre de
 * réparation » de la fiche du contrat. Les règles sont testées dans MaintenanceOrderTest ;
 * ici, le câblage des écrans et les droits par profil (D70).
 */

beforeEach(function () {
    customersFoundByAllUsers();
    CarbonImmutable::setTestNow('2027-03-01 08:00');
    Storage::fake(PrivateFiles::DISK);

    $this->admin = withTwoFactor(userWithProfile(Role::Admin));
    $this->sfax = Agency::factory()->create(['code' => 'SFX', 'name' => 'Sfax']);
    $this->sousse = Agency::factory()->create(['code' => 'SOU', 'name' => 'Sousse']);
    $this->agentSfax = userWithProfile(Role::AgencyUser, ['agency_id' => $this->sfax->id]);
    $this->agentSousse = userWithProfile(Role::AgencyUser, ['agency_id' => $this->sousse->id]);
    $this->category = VehicleCategory::factory()->create();
    $this->vehicle = Vehicle::factory()->create(['agency_id' => $this->sfax->id, 'vehicle_category_id' => $this->category->id])->refresh();
    $this->sousseVehicle = Vehicle::factory()->create(['agency_id' => $this->sousse->id, 'vehicle_category_id' => $this->category->id])->refresh();
    $this->garage = Supplier::query()->create(['type' => 'garage', 'name' => 'Garage El Amel', 'is_active' => true]);
});

afterEach(fn () => CarbonImmutable::setTestNow());

function screenOrder(?Vehicle $vehicle = null): MaintenanceOrder
{
    return app(PlanMaintenanceOrder::class)->handle([
        'vehicle_id' => ($vehicle ?? test()->vehicle)->id, 'type' => 'repair', 'supplier_id' => test()->garage->id,
        'planned_start_at' => '2027-03-02 08:00', 'planned_end_at' => '2027-03-03 18:00', 'description' => 'Pare-chocs arrière à reprendre',
    ], test()->admin)->order;
}

it('lets an agency user create an order for a vehicle of its agency from the screen', function () {
    $this->actingAs($this->agentSfax);

    Livewire::test(CreateMaintenanceOrder::class)
        ->assertFormFieldExists('vehicle_id')
        ->fillForm([
            'vehicle_id' => $this->vehicle->id, 'type' => 'repair', 'supplier_id' => $this->garage->id,
            'planned_start_at' => '2027-03-02 08:00', 'planned_end_at' => '2027-03-03 18:00', 'description' => 'Rayure profonde sur l\'aile',
        ])
        ->call('create')
        ->assertHasNoFormErrors();

    $order = MaintenanceOrder::query()->sole();
    expect($order->number)->toBe('OR-2027-00001')->and($order->agency_id)->toBe($this->sfax->id);
});

it('refuses a forged vehicle of another agency on the create screen', function () {
    $this->actingAs($this->agentSfax);

    Livewire::test(CreateMaintenanceOrder::class)
        ->fillForm([
            'vehicle_id' => $this->sousseVehicle->id, 'type' => 'repair',
            'planned_start_at' => '2027-03-02 08:00', 'planned_end_at' => '2027-03-03 18:00', 'description' => 'Tentative hors agence',
        ])
        ->call('create');

    expect(MaintenanceOrder::query()->withoutGlobalScopes()->count())->toBe(0);
});

it('shows the agency user start and edit, never amount, completion nor cancellation (D70)', function () {
    $order = screenOrder();
    $this->actingAs($this->agentSfax);

    Livewire::test(ViewMaintenanceOrder::class, ['record' => $order->getRouteKey()])
        ->assertSee('Ordre de réparation OR-2027-00001')
        ->assertSee('Effet sur les réservations')
        ->assertActionVisible('start')
        ->assertActionVisible('edit')
        ->assertActionHidden('amount')
        ->assertActionHidden('complete')
        ->assertActionHidden('cancel')
        ->callAction('start')
        ->assertHasNoActionErrors();

    expect($order->refresh()->status)->toBe(MaintenanceOrderStatus::InProgress)
        ->and($this->vehicle->refresh()->status)->toBe(VehicleStatus::Maintenance);
});

it('lets the head office complete an order with the supplier invoice from the screen', function () {
    $order = screenOrder();
    app(StartMaintenanceOrder::class)->handle($order, $this->admin);
    $upload = PrivateFiles::UPLOAD_DIRECTORY.'/facture.pdf';
    Storage::disk(PrivateFiles::DISK)->put($upload, "%PDF-1.4\n1 0 obj << /Type /Catalog >> endobj\ntrailer << /Root 1 0 R >>\n%%EOF\n");
    $this->actingAs($this->admin);

    Livewire::test(ViewMaintenanceOrder::class, ['record' => $order->getRouteKey()])
        ->assertActionVisible('complete')
        ->callAction('complete', [
            'without_cost' => false, 'document_number' => 'F-552', 'amount_excl_tax' => '168,000', 'tax_rate' => '19',
            'spent_on' => '2027-03-03', 'charge_month' => '2027-03-03', 'file' => [$upload], 'ended_mileage' => $this->vehicle->mileage,
        ])
        ->assertHasNoActionErrors();

    $expense = Expense::query()->sole();
    expect($order->refresh()->status)->toBe(MaintenanceOrderStatus::Done)
        ->and($expense->amount_incl_tax->toDecimalString())->toBe('199.920')
        ->and($this->vehicle->refresh()->status)->toBe(VehicleStatus::Available);

    // Justificatif servi après la policy de l'ordre (portée de l'agence).
    $this->get(route('filament.admin.private-files.maintenance-order', ['order' => $order->id]))->assertOk();
    $this->actingAs($this->agentSousse)->get(route('filament.admin.private-files.maintenance-order', ['order' => $order->id]))->assertNotFound();
});

it('hides an order of another agency from the agency user (RG-13)', function () {
    $order = screenOrder($this->sousseVehicle);

    $this->actingAs($this->agentSfax)->get(MaintenanceOrderResource::getUrl('view', ['record' => $order]))->assertNotFound();
    $this->actingAs($this->agentSousse)->get(MaintenanceOrderResource::getUrl('view', ['record' => $order]))->assertOk();
    $this->actingAs($this->agentSfax)->get(MaintenanceOrderResource::getUrl('index'))->assertOk()->assertDontSee($order->number);
});

it('opens a repair order from the contract of a vehicle returned to repair', function () {
    $customer = Customer::factory()->create(['origin_agency_id' => $this->sfax->id]);
    $contract = Contract::query()->withoutGlobalScopes()->create([
        'number' => 'CTR-2027-00007', 'agency_id' => $this->sfax->id, 'return_agency_id' => $this->sfax->id, 'vehicle_id' => $this->vehicle->id,
        'vehicle_category_id' => $this->category->id, 'customer_id' => $customer->id, 'starts_at' => '2027-02-25 09:00', 'ends_at' => '2027-02-28 18:00',
        'departed_at' => '2027-02-25 09:00', 'returned_at' => '2027-02-28 17:00', 'status' => ContractStatus::Returned,
        'mileage_policy' => Contract::MILEAGE_UNLIMITED, 'fuel_policy' => Contract::FUEL_SAME_LEVEL, 'daily_rate_amount' => '100.000',
        'rental_amount' => '300.000', 'options_amount' => '0.000', 'total_amount' => '300.000', 'quote' => [],
    ]);
    $this->vehicle->forceFill(['status' => VehicleStatus::Maintenance])->saveQuietly();
    VehicleStatusLog::query()->create([
        'vehicle_id' => $this->vehicle->id, 'from_status' => VehicleStatus::Rented, 'to_status' => VehicleStatus::Maintenance,
        'cause_type' => $contract->getMorphClass(), 'cause_id' => $contract->id, 'occurred_at' => '2027-02-28 17:00',
    ]);
    $this->actingAs($this->agentSfax);

    Livewire::test(ViewContract::class, ['record' => $contract->getRouteKey()])
        ->assertActionVisible('openRepairOrder')
        ->callAction('openRepairOrder', ['type' => 'repair', 'planned_end_at' => '2027-03-03 18:00', 'description' => 'Rétroviseur cassé au retour'])
        ->assertHasNoActionErrors();

    $order = MaintenanceOrder::query()->sole();
    expect($order->contract_id)->toBe($contract->id)->and($order->status)->toBe(MaintenanceOrderStatus::InProgress);

    Livewire::test(ViewContract::class, ['record' => $contract->getRouteKey()])->assertActionHidden('openRepairOrder');
});
