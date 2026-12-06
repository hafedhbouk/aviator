<?php

use App\Domain\Availability\Actions\AssignVehicle;
use App\Domain\Availability\Actions\SaveReservation;
use App\Domain\Availability\AvailabilityQuery;
use App\Domain\Availability\Period;
use App\Domain\Expenses\Exceptions\ExpenseException;
use App\Domain\Fleet\Actions\EndMaintenance;
use App\Domain\Fleet\Exceptions\FleetException;
use App\Domain\Fleet\VehicleStatusService;
use App\Domain\Maintenance\Actions\CancelMaintenanceOrder;
use App\Domain\Maintenance\Actions\CompleteMaintenanceOrder;
use App\Domain\Maintenance\Actions\DeclareIncident;
use App\Domain\Maintenance\Actions\OpenOrderFromReturn;
use App\Domain\Maintenance\Actions\PlanMaintenanceOrder;
use App\Domain\Maintenance\Actions\RescheduleMaintenanceOrder;
use App\Domain\Maintenance\Actions\SetMaintenanceAmount;
use App\Domain\Maintenance\Actions\StartMaintenanceOrder;
use App\Domain\Maintenance\AffectedReservations;
use App\Domain\Maintenance\Exceptions\MaintenanceException;
use App\Domain\Setup\Actions\SaveRatePlan;
use App\Domain\Setup\Actions\SaveSeason;
use App\Enums\ContractStatus;
use App\Enums\ExpenseNature;
use App\Enums\MaintenanceOrderStatus;
use App\Enums\VehicleStatus;
use App\Models\Agency;
use App\Models\Contract;
use App\Models\Customer;
use App\Models\Expense;
use App\Models\MaintenanceOrder;
use App\Models\Supplier;
use App\Models\Vehicle;
use App\Models\VehicleBlock;
use App\Models\VehicleCategory;
use App\Models\VehicleDocument;
use App\Models\VehicleStatusLog;
use App\Support\Authorization\Role;
use App\Support\Files\PrivateFiles;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Spatie\Activitylog\Models\Activity;

uses(RefreshDatabase::class);

/*
 * Phase 8, lot L2 : ordres de maintenance (G-02, G-03, D67, D69, D70). Effet réel sur la
 * disponibilité (AvailabilityQuery), le statut du véhicule, l'occupation, la dépense créée
 * à la fin, la réaffectation des réservations touchées.
 */

beforeEach(function () {
    customersFoundByAllUsers();
    Storage::fake(PrivateFiles::DISK);
    CarbonImmutable::setTestNow('2027-03-01 08:00');

    $this->superAdmin = withTwoFactor(userWithProfile(Role::SuperAdmin));
    $this->admin = withTwoFactor(userWithProfile(Role::Admin));
    $this->sfax = Agency::factory()->create(['code' => 'SFX', 'name' => 'Sfax']);
    $this->sousse = Agency::factory()->create(['code' => 'SOU', 'name' => 'Sousse']);
    $this->agentSfax = userWithProfile(Role::AgencyUser, ['agency_id' => $this->sfax->id]);
    $this->agentSousse = userWithProfile(Role::AgencyUser, ['agency_id' => $this->sousse->id]);

    $this->category = VehicleCategory::factory()->create(['code' => 'CIT', 'name' => 'Citadine', 'preparation_buffer_minutes' => 60]);
    $season = app(SaveSeason::class)->handle(null, ['name' => 'Année 2027', 'starts_on' => '2027-01-01', 'ends_on' => '2027-12-31'], $this->admin);
    app(SaveRatePlan::class)->handle(null, [
        'vehicle_category_id' => $this->category->id, 'season_id' => $season->id, 'agency_id' => null,
        'valid_from' => '2027-01-01', 'valid_to' => null, 'is_active' => true,
        'lines' => [['min_days' => 1, 'max_days' => null, 'daily_amount' => '100,000']],
    ], $this->admin);

    $this->vehicleA = maintenanceVehicle($this->sfax->id);
    $this->vehicleB = maintenanceVehicle($this->sfax->id);
    $this->sousseVehicle = maintenanceVehicle($this->sousse->id);
    $this->customer = Customer::factory()->create(['origin_agency_id' => $this->sfax->id]);
    $this->garage = Supplier::query()->create(['type' => 'garage', 'name' => 'Garage Ben Salah', 'tax_id' => '1234567A', 'is_active' => true]);
});

afterEach(fn () => CarbonImmutable::setTestNow());

function maintenanceVehicle(int $agencyId): Vehicle
{
    $vehicle = Vehicle::factory()->create(['agency_id' => $agencyId, 'vehicle_category_id' => test()->category->id])->refresh();
    VehicleDocument::query()->create(['vehicle_id' => $vehicle->id, 'type' => 'insurance', 'valid_from' => '2027-01-01', 'valid_until' => '2027-12-31']);
    VehicleDocument::query()->create(['vehicle_id' => $vehicle->id, 'type' => 'technical_inspection', 'valid_from' => '2027-01-01', 'valid_until' => '2027-12-31']);

    return $vehicle;
}

/**
 * @param  array<string, mixed>  $overrides
 */
function planOrder(array $overrides = [], $actor = null): MaintenanceOrder
{
    return app(PlanMaintenanceOrder::class)->handle([
        'vehicle_id' => test()->vehicleA->id, 'type' => 'repair', 'supplier_id' => test()->garage->id,
        'planned_start_at' => '2027-03-05 08:00', 'planned_end_at' => '2027-03-07 18:00',
        'description' => 'Remplacement des plaquettes avant', ...$overrides,
    ], $actor ?? test()->agentSfax)->order;
}

function maintenanceAvailableIds(string $from, string $to): array
{
    return array_column(app(AvailabilityQuery::class)->vehicles(test()->sfax->id, test()->category->id, Period::between($from, $to)), 'vehicle_id');
}

/**
 * @param  array<string, mixed>  $overrides
 */
function invoiceData(array $overrides = []): array
{
    return ['file' => maintenanceUpload(), 'amount_excl_tax' => '168.000', 'tax_rate' => '19', 'document_number' => 'FA-2027-118', 'spent_on' => '2027-03-07', 'charge_month' => '2027-03-15', ...$overrides];
}

function maintenanceUpload(string $name = 'facture.pdf'): string
{
    $path = PrivateFiles::UPLOAD_DIRECTORY.'/'.uniqid().'-'.$name;
    Storage::disk(PrivateFiles::DISK)->put($path, '%PDF-1.4
1 0 obj << /Type /Catalog >> endobj
trailer << /Root 1 0 R >>
%%EOF
');

    return $path;
}

it('numbers a planned order and makes the vehicle unbookable during the planned period (G-03)', function () {
    $order = planOrder();

    expect($order->number)->toBe('OR-2027-00001')
        ->and($order->agency_id)->toBe($this->sfax->id)
        ->and($order->status)->toBe(MaintenanceOrderStatus::Planned)
        ->and(maintenanceAvailableIds('2027-03-06 09:00', '2027-03-06 18:00'))->not->toContain($this->vehicleA->id)
        ->and(maintenanceAvailableIds('2027-03-08 09:00', '2027-03-09 18:00'))->toContain($this->vehicleA->id)
        ->and($this->vehicleA->refresh()->status)->toBe(VehicleStatus::Available);
});

it('puts the vehicle in maintenance when the order starts, then back to available at the end with one expense', function () {
    $order = planOrder();
    CarbonImmutable::setTestNow('2027-03-04 10:00');

    app(StartMaintenanceOrder::class)->handle($order, $this->agentSfax);

    expect($order->status)->toBe(MaintenanceOrderStatus::InProgress)
        ->and($order->started_at->toDateTimeString())->toBe('2027-03-04 10:00:00')
        ->and($this->vehicleA->refresh()->status)->toBe(VehicleStatus::Maintenance)
        // Démarrage en avance : l'occupation commence maintenant.
        ->and(maintenanceAvailableIds('2027-03-04 12:00', '2027-03-04 16:00'))->not->toContain($this->vehicleA->id);

    CarbonImmutable::setTestNow('2027-03-06 17:00');
    $done = app(CompleteMaintenanceOrder::class)->handle($order, invoiceData(['ended_mileage' => $this->vehicleA->mileage + 12]), $this->admin);

    $expense = Expense::query()->sole();
    expect($done->status)->toBe(MaintenanceOrderStatus::Done)
        ->and($this->vehicleA->refresh()->status)->toBe(VehicleStatus::Available)
        ->and(VehicleBlock::query()->where('source_type', $order->getMorphClass())->where('source_id', $order->id)->value('active'))->toBeFalsy()
        ->and(maintenanceAvailableIds('2027-03-07 08:00', '2027-03-07 12:00'))->toContain($this->vehicleA->id)
        ->and($expense->maintenance_order_id)->toBe($order->id)
        ->and($expense->nature)->toBe(ExpenseNature::Repair)
        ->and($expense->supplier_id)->toBe($this->garage->id)
        ->and($expense->amount_excl_tax->toDecimalString())->toBe('168.000')
        ->and($expense->tax_amount->toDecimalString())->toBe('31.920')
        ->and($expense->amount_incl_tax->toDecimalString())->toBe('199.920')
        ->and($expense->charge_month->toDateString())->toBe('2027-03-01')
        ->and($expense->file_path)->toStartWith("maintenance-orders/{$order->id}/")
        ->and(Storage::disk(PrivateFiles::DISK)->exists((string) $expense->file_path))->toBeTrue()
        ->and($done->amount?->toDecimalString())->toBe('168.000')
        ->and($done->ended_mileage)->toBe($this->vehicleA->mileage);
});

it('records the supplier tax amount as written on the invoice when it differs from the proposal (D68)', function () {
    $order = planOrder();
    app(StartMaintenanceOrder::class)->handle($order, $this->agentSfax);

    app(CompleteMaintenanceOrder::class)->handle($order, invoiceData(['amount_excl_tax' => '100.005', 'tax_rate' => '7', 'tax_amount' => '7.000']), $this->admin);

    $expense = Expense::query()->sole();
    expect($expense->tax_amount->toDecimalString())->toBe('7.000')
        ->and((string) $expense->tax_rate)->toBe('7.0000')
        ->and($expense->amount_incl_tax->toDecimalString())->toBe('107.005');
});

it('requires the supplier invoice or an explicit no-cost completion', function () {
    $order = planOrder();
    app(StartMaintenanceOrder::class)->handle($order, $this->agentSfax);

    expect(fn () => app(CompleteMaintenanceOrder::class)->handle($order, [], $this->admin))->toThrow(MaintenanceException::class)
        ->and(fn () => app(CompleteMaintenanceOrder::class)->handle($order, [...invoiceData(), 'file' => null], $this->admin))
        ->toThrow(MaintenanceException::class, 'justificatif obligatoire');

    app(CompleteMaintenanceOrder::class)->handle($order, ['without_cost' => true], $this->admin);

    expect($order->status)->toBe(MaintenanceOrderStatus::Done)
        ->and(Expense::query()->count())->toBe(0);
});

it('refuses a second expense for the same supplier document (RG-17)', function () {
    $first = planOrder();
    app(StartMaintenanceOrder::class)->handle($first, $this->agentSfax);
    app(CompleteMaintenanceOrder::class)->handle($first, invoiceData(), $this->admin);

    $second = planOrder(['vehicle_id' => $this->vehicleB->id]);
    app(StartMaintenanceOrder::class)->handle($second, $this->agentSfax);

    expect(fn () => app(CompleteMaintenanceOrder::class)->handle($second, invoiceData(), $this->admin))->toThrow(ExpenseException::class)
        ->and($second->refresh()->status)->toBe(MaintenanceOrderStatus::InProgress)
        ->and($this->vehicleB->refresh()->status)->toBe(VehicleStatus::Maintenance)
        ->and(Expense::query()->count())->toBe(1);
});

it('lists the reservations hit by an urgent repair with a replacement, and reassigns only on request (D69)', function () {
    $reservation = app(SaveReservation::class)->handle(null, [
        'customer_id' => $this->customer->id, 'agency_id' => $this->sfax->id, 'vehicle_category_id' => $this->category->id,
        'vehicle_id' => $this->vehicleA->id, 'starts_at' => '2027-03-06 09:00', 'ends_at' => '2027-03-08 09:00',
    ], $this->agentSfax);

    $planned = app(PlanMaintenanceOrder::class)->handle([
        'vehicle_id' => $this->vehicleA->id, 'type' => 'repair', 'planned_start_at' => '2027-03-05 08:00',
        'planned_end_at' => '2027-03-07 18:00', 'description' => 'Embrayage à remplacer',
    ], $this->agentSfax);

    $affected = app(AffectedReservations::class)->for($planned->order);

    expect($planned->overlapping)->toHaveCount(1)
        ->and($affected)->toHaveCount(1)
        ->and($affected[0]['reservation']->id)->toBe($reservation->id)
        ->and(array_column($affected[0]['candidates'], 'vehicle_id'))->toBe([$this->vehicleB->id])
        // Rien n'est déplacé tant que l'agent ne réaffecte pas.
        ->and($reservation->refresh()->vehicle_id)->toBe($this->vehicleA->id);

    app(AssignVehicle::class)->handle($reservation, $this->vehicleB->id, $this->agentSfax);

    expect($reservation->refresh()->vehicle_id)->toBe($this->vehicleB->id)
        ->and(app(AffectedReservations::class)->for($planned->order))->toBe([]);
});

it('refuses to start on a rented vehicle and lets an agency act only on its own vehicles (D70)', function () {
    expect(fn () => planOrder(['vehicle_id' => $this->sousseVehicle->id], $this->agentSfax))->toThrow(MaintenanceException::class)
        ->and(MaintenanceOrder::query()->withoutGlobalScopes()->count())->toBe(0);

    $order = planOrder();
    expect(fn () => app(StartMaintenanceOrder::class)->handle($order, $this->agentSousse))->toThrow(MaintenanceException::class);

    $this->vehicleA->forceFill(['status' => VehicleStatus::Rented])->saveQuietly();
    expect(fn () => app(StartMaintenanceOrder::class)->handle($order, $this->agentSfax))->toThrow(MaintenanceException::class)
        ->and($order->refresh()->status)->toBe(MaintenanceOrderStatus::Planned);
});

it('reserves amount, completion and cancellation to the head office (D70)', function () {
    $order = planOrder();
    app(StartMaintenanceOrder::class)->handle($order, $this->agentSfax);

    expect(fn () => app(SetMaintenanceAmount::class)->handle($order, ['amount_kind' => 'quote', 'amount' => '150', 'charge_month' => '2027-03-01'], $this->agentSfax))
        ->toThrow(MaintenanceException::class)
        ->and(fn () => app(CompleteMaintenanceOrder::class)->handle($order, invoiceData(), $this->agentSfax))->toThrow(MaintenanceException::class)
        ->and(fn () => app(CancelMaintenanceOrder::class)->handle($order, 'Erreur de saisie', $this->agentSfax))->toThrow(MaintenanceException::class);

    $quoted = app(SetMaintenanceAmount::class)->handle($order, ['amount_kind' => 'quote', 'amount' => '150', 'charge_month' => '2027-03-20'], $this->admin);

    expect($quoted->amount?->toDecimalString())->toBe('150.000')
        ->and($quoted->charge_month?->toDateString())->toBe('2027-03-01')
        ->and(Expense::query()->count())->toBe(0);
});

it('cancels with a reason, frees the vehicle and records no expense', function () {
    $order = planOrder();
    app(StartMaintenanceOrder::class)->handle($order, $this->agentSfax);

    expect(fn () => app(CancelMaintenanceOrder::class)->handle($order, 'non', $this->admin))->toThrow(MaintenanceException::class);

    app(CancelMaintenanceOrder::class)->handle($order, 'Panne résolue sans intervention', $this->admin);

    expect($order->status)->toBe(MaintenanceOrderStatus::Cancelled)
        ->and($order->cancellation_reason)->toBe('Panne résolue sans intervention')
        ->and($this->vehicleA->refresh()->status)->toBe(VehicleStatus::Available)
        ->and(maintenanceAvailableIds('2027-03-06 09:00', '2027-03-06 18:00'))->toContain($this->vehicleA->id)
        ->and(Expense::query()->count())->toBe(0)
        ->and(fn () => app(CancelMaintenanceOrder::class)->handle($order, 'Deuxième annulation', $this->admin))->toThrow(MaintenanceException::class);
});

it('keeps the vehicle in maintenance while another order is still in progress', function () {
    $first = planOrder();
    $second = planOrder(['type' => 'inspection', 'description' => 'Contrôle technique annuel']);
    app(StartMaintenanceOrder::class)->handle($first, $this->agentSfax);
    app(StartMaintenanceOrder::class)->handle($second, $this->agentSfax);

    app(CompleteMaintenanceOrder::class)->handle($first, ['without_cost' => true], $this->admin);
    expect($this->vehicleA->refresh()->status)->toBe(VehicleStatus::Maintenance);

    app(CompleteMaintenanceOrder::class)->handle($second, ['without_cost' => true], $this->admin);
    expect($this->vehicleA->refresh()->status)->toBe(VehicleStatus::Available);
});

it('extends an order in progress with a reason, and the planning follows', function () {
    $order = planOrder();
    app(StartMaintenanceOrder::class)->handle($order, $this->agentSfax);
    $data = ['type' => 'repair', 'supplier_id' => $this->garage->id, 'planned_end_at' => '2027-03-10 18:00', 'description' => $order->description];

    expect(fn () => app(RescheduleMaintenanceOrder::class)->handle($order, $data, $this->agentSfax))->toThrow(MaintenanceException::class);

    app(RescheduleMaintenanceOrder::class)->handle($order, $data, $this->agentSfax, 'Pièce en commande');

    expect($order->planned_end_at->toDateTimeString())->toBe('2027-03-10 18:00:00')
        ->and($order->started_at?->toDateTimeString())->toBe('2027-03-01 08:00:00')
        ->and(maintenanceAvailableIds('2027-03-09 09:00', '2027-03-09 12:00'))->not->toContain($this->vehicleA->id);
});

it('refuses an order with an end before its start or an inactive supplier', function () {
    $this->garage->update(['is_active' => false]);

    expect(fn () => planOrder(['planned_end_at' => '2027-03-04 08:00', 'supplier_id' => null]))->toThrow(MaintenanceException::class)
        ->and(fn () => planOrder())->toThrow(MaintenanceException::class);
});

it('opens a repair order from a return that sent the vehicle to repair, once', function () {
    $contract = Contract::query()->withoutGlobalScopes()->create([
        'number' => 'CTR-2027-00001', 'agency_id' => $this->sfax->id, 'return_agency_id' => $this->sfax->id,
        'vehicle_id' => $this->vehicleA->id, 'vehicle_category_id' => $this->category->id, 'customer_id' => $this->customer->id,
        'starts_at' => '2027-02-25 09:00', 'ends_at' => '2027-02-28 18:00', 'departed_at' => '2027-02-25 09:00', 'returned_at' => '2027-02-28 17:00',
        'status' => ContractStatus::Returned, 'mileage_policy' => Contract::MILEAGE_UNLIMITED, 'fuel_policy' => Contract::FUEL_SAME_LEVEL,
        'daily_rate_amount' => '100.000', 'rental_amount' => '300.000', 'options_amount' => '0.000', 'total_amount' => '300.000', 'quote' => [],
    ]);
    $data = ['type' => 'repair', 'planned_end_at' => '2027-03-03 18:00', 'description' => 'Rétroviseur cassé au retour'];

    expect(fn () => app(OpenOrderFromReturn::class)->handle($contract, $data, $this->agentSfax))->toThrow(MaintenanceException::class);

    $this->vehicleA->forceFill(['status' => VehicleStatus::Maintenance])->saveQuietly();
    VehicleStatusLog::query()->create([
        'vehicle_id' => $this->vehicleA->id, 'from_status' => VehicleStatus::Rented, 'to_status' => VehicleStatus::Maintenance,
        'cause_type' => $contract->getMorphClass(), 'cause_id' => $contract->id, 'occurred_at' => '2027-02-28 17:00',
    ]);

    $order = app(OpenOrderFromReturn::class)->handle($contract, $data, $this->agentSfax)->order;

    expect($order->status)->toBe(MaintenanceOrderStatus::InProgress)
        ->and($order->contract_id)->toBe($contract->id)
        ->and($order->started_at?->toDateTimeString())->toBe('2027-02-28 17:00:00')
        ->and(fn () => app(OpenOrderFromReturn::class)->handle($contract, $data, $this->agentSfax))->toThrow(MaintenanceException::class)
        // D47 : la fin d'intervention sans ordre est refusée tant que l'ordre est en cours.
        ->and(fn () => app(EndMaintenance::class)->handle($this->vehicleA->refresh(), 'Réparé par le garage', $this->admin))->toThrow(FleetException::class);
});

it('leaves maintenance to unavailable while an incident declared during the repair is still open (G-06)', function () {
    $order = planOrder();
    app(StartMaintenanceOrder::class)->handle($order, $this->agentSfax);
    $incident = app(DeclareIncident::class)->handle([
        'vehicle_id' => $this->vehicleA->id, 'occurred_at' => '2027-03-01 07:30', 'location' => 'Atelier du garage',
        'description' => 'Choc constaté sur le pare-chocs pendant la réparation.',
    ], $this->agentSfax);

    expect($this->vehicleA->refresh()->status)->toBe(VehicleStatus::Maintenance);

    app(CompleteMaintenanceOrder::class)->handle($order, ['without_cost' => true], $this->admin);

    $log = VehicleStatusLog::query()->where('vehicle_id', $this->vehicleA->id)->latest('id')->first();
    expect($this->vehicleA->refresh()->status)->toBe(VehicleStatus::Unavailable)
        ->and($log->cause_id)->toBe($incident->id);
});

it('ends a maintenance without order to unavailable while the vehicle is set aside or has an open incident (D47)', function () {
    app(VehicleStatusService::class)->transition($this->vehicleB, VehicleStatus::Maintenance, actor: $this->admin, reason: 'Révision');
    app(DeclareIncident::class)->handle([
        'vehicle_id' => $this->vehicleB->id, 'occurred_at' => '2027-03-01 07:30', 'location' => 'Parking de l\'agence',
        'description' => 'Rétroviseur arraché, constat en attente.',
    ], $this->agentSfax);

    app(EndMaintenance::class)->handle($this->vehicleB->refresh(), 'Révision terminée', $this->admin);

    expect($this->vehicleB->refresh()->status)->toBe(VehicleStatus::Unavailable);
});

it('puts the vehicle back to reserved at once when a departure is near after the repair', function () {
    $order = planOrder(['planned_start_at' => '2027-03-01 08:00', 'planned_end_at' => '2027-03-01 18:00']);
    app(SaveReservation::class)->handle(null, [
        'customer_id' => $this->customer->id, 'agency_id' => $this->sfax->id, 'vehicle_category_id' => $this->category->id,
        'vehicle_id' => $this->vehicleA->id, 'starts_at' => '2027-03-02 09:00', 'ends_at' => '2027-03-04 09:00',
    ], $this->agentSfax);
    app(StartMaintenanceOrder::class)->handle($order, $this->agentSfax);

    // Fin à 12 h : départ le lendemain à 9 h, dans la fenêtre de 24 h.
    CarbonImmutable::setTestNow('2027-03-01 12:00');
    app(CompleteMaintenanceOrder::class)->handle($order, ['without_cost' => true], $this->admin);

    expect($this->vehicleA->refresh()->status)->toBe(VehicleStatus::Reserved);
});

it('keeps the reason of an extension in the audit log, and checks the new end against the real start', function () {
    $order = planOrder();
    CarbonImmutable::setTestNow('2027-03-06 10:00');
    app(StartMaintenanceOrder::class)->handle($order, $this->agentSfax);
    $data = ['type' => 'repair', 'supplier_id' => $this->garage->id, 'description' => $order->description];

    // Après le début prévu mais avant le début réel : refusé.
    expect(fn () => app(RescheduleMaintenanceOrder::class)->handle($order, $data + ['planned_end_at' => '2027-03-05 20:00'], $this->agentSfax, 'Erreur de saisie'))
        ->toThrow(MaintenanceException::class);

    app(RescheduleMaintenanceOrder::class)->handle($order, $data + ['planned_end_at' => '2027-03-10 18:00'], $this->agentSfax, 'Pièce en commande');

    $logged = Activity::query()->where('event', 'maintenance_rescheduled')->sole();
    expect($logged->properties['reason'])->toBe('Pièce en commande')
        ->and($logged->properties['planned_end_at'])->toBe(['old' => '2027-03-07 18:00:00', 'new' => '2027-03-10 18:00:00'])
        ->and($logged->causer_id)->toBe($this->agentSfax->id)
        ->and($logged->subject_id)->toBe($order->id);
});
