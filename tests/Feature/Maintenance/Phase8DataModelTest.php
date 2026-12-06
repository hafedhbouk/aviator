<?php

use App\Enums\AccountingJournal;
use App\Enums\ExpenseNature;
use App\Enums\ExpenseStatus;
use App\Enums\ExportFormat;
use App\Enums\ExportPeriodStatus;
use App\Enums\IncidentStatus;
use App\Enums\MaintenanceOrderStatus;
use App\Enums\MaintenanceType;
use App\Models\Agency;
use App\Models\Expense;
use App\Models\ExportFile;
use App\Models\ExportPeriod;
use App\Models\Incident;
use App\Models\MaintenanceOrder;
use App\Models\MaintenancePlan;
use App\Models\Vehicle;
use App\Models\VehicleCategory;
use App\Support\Agency\AgencyAccessException;
use App\Support\Authorization\Role;
use App\Support\Documents\NumberedDocumentException;
use App\Support\Ui\PresentsStatus;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

/*
 * Phase 8, lot L1 : tables, modèles et policies des modules G et H (D67, D70, D73, D74).
 * Les règles métier (démarrage, fin, dépense, clôture) sont testées avec leurs lots.
 */

beforeEach(function () {
    $this->sfax = Agency::factory()->create(['code' => 'SFX', 'name' => 'Sfax']);
    $this->sousse = Agency::factory()->create(['code' => 'SOU', 'name' => 'Sousse']);
    $this->superAdmin = userWithProfile(Role::SuperAdmin);
    $this->admin = userWithProfile(Role::Admin);
    $this->agentSfax = userWithProfile(Role::AgencyUser, ['agency_id' => $this->sfax->id]);
    $this->agentSousse = userWithProfile(Role::AgencyUser, ['agency_id' => $this->sousse->id]);

    $category = VehicleCategory::factory()->create();
    $this->sfaxVehicle = Vehicle::factory()->create(['agency_id' => $this->sfax->id, 'current_agency_id' => $this->sfax->id, 'vehicle_category_id' => $category->id]);
    $this->sousseVehicle = Vehicle::factory()->create(['agency_id' => $this->sousse->id, 'current_agency_id' => $this->sousse->id, 'vehicle_category_id' => $category->id]);

    $this->sousseOrder = p8Order($this->sousseVehicle, 'OR-2026-00001');
    $this->sousseIncident = Incident::query()->create([
        'number' => 'SN-2026-00001', 'vehicle_id' => $this->sousseVehicle->id, 'agency_id' => $this->sousse->id,
        'occurred_at' => '2026-12-01 10:00', 'description' => 'Choc arrière sur parking', 'status' => IncidentStatus::Open,
    ]);
    $this->expense = p8Expense($this->sousseVehicle);
    $this->period = ExportPeriod::query()->create(['month' => '2026-11-01', 'status' => ExportPeriodStatus::Open]);
});

function p8Order(Vehicle $vehicle, string $number, MaintenanceOrderStatus $status = MaintenanceOrderStatus::Planned): MaintenanceOrder
{
    return MaintenanceOrder::query()->create([
        'number' => $number, 'vehicle_id' => $vehicle->id, 'agency_id' => $vehicle->current_agency_id,
        'type' => MaintenanceType::Repair, 'planned_start_at' => '2026-12-02 08:00', 'planned_end_at' => '2026-12-03 18:00',
        'status' => $status, 'description' => 'Remplacement des plaquettes',
    ]);
}

/**
 * @param  array<string, mixed>  $attributes
 */
function p8Expense(Vehicle $vehicle, array $attributes = []): Expense
{
    return Expense::query()->create([
        'vehicle_id' => $vehicle->id, 'agency_id' => $vehicle->current_agency_id, 'nature' => ExpenseNature::Repair,
        'document_number' => 'FA-118', 'spent_on' => '2026-12-03', 'amount_excl_tax' => '100.000', 'tax_rate' => '19',
        'tax_amount' => '19.000', 'amount_incl_tax' => '119.000', 'charge_month' => '2026-12-01', 'status' => ExpenseStatus::Recorded,
        ...$attributes,
    ]);
}

it('stores amounts as exact decimals and enums with their labels', function () {
    $expense = $this->expense->refresh();

    expect((string) $expense->amount_incl_tax)->toContain('119')
        ->and((string) $expense->tax_rate)->toBe('19.0000')
        ->and($expense->charge_month->toDateString())->toBe('2026-12-01')
        ->and($expense->nature->label())->toBe('Réparations');

    foreach ([MaintenanceOrderStatus::cases(), IncidentStatus::cases(), ExpenseStatus::cases(), ExportPeriodStatus::cases()] as $cases) {
        foreach ($cases as $case) {
            expect($case)->toBeInstanceOf(PresentsStatus::class)
                ->and($case->label())->not->toBe('')
                ->and($case->glyph())->not->toBe('');
        }
    }
});

it('gives the default permissions of D70 to each profile', function () {
    $expect = [
        // [super admin, admin, agent]
        'maintenance.manage' => [true, true, false],
        'expenses.manage' => [true, true, false],
        'exports.accounting' => [true, true, false],
        'exports.reopen' => [true, false, false],
    ];

    foreach ($expect as $permission => [$sa, $admin, $agent]) {
        expect($this->superAdmin->can($permission))->toBe($sa, "super admin, {$permission}")
            ->and($this->admin->can($permission))->toBe($admin, "admin, {$permission}")
            ->and($this->agentSfax->can($permission))->toBe($agent, "agent, {$permission}");
    }
});

it('lets an agency user follow the maintenance of its own agency only', function () {
    $sfaxOrder = p8Order($this->sfaxVehicle, 'OR-2026-00002');

    expect($this->agentSfax->can('viewAny', MaintenanceOrder::class))->toBeTrue()
        ->and($this->agentSfax->can('create', MaintenanceOrder::class))->toBeTrue()
        ->and($this->agentSfax->can('view', $sfaxOrder))->toBeTrue()
        ->and($this->agentSfax->can('start', $sfaxOrder))->toBeTrue()
        ->and($this->agentSfax->can('update', $sfaxOrder))->toBeTrue()
        // Montant, fin et annulation : admin et super admin (D70).
        ->and($this->agentSfax->can('setAmount', $sfaxOrder))->toBeFalse()
        ->and($this->agentSfax->can('cancel', $sfaxOrder))->toBeFalse()
        // Autre agence : ni lecture, ni action.
        ->and($this->agentSfax->can('view', $this->sousseOrder))->toBeFalse()
        ->and($this->agentSfax->can('start', $this->sousseOrder))->toBeFalse()
        ->and($this->agentSfax->can('view', $this->sousseIncident))->toBeFalse()
        ->and($this->agentSousse->can('view', $this->sousseIncident))->toBeTrue()
        ->and($this->agentSousse->can('update', $this->sousseIncident))->toBeTrue()
        ->and($this->agentSousse->can('settle', $this->sousseIncident))->toBeFalse();

    $this->actingAs($this->agentSfax);
    expect(MaintenanceOrder::query()->pluck('number')->all())->toBe(['OR-2026-00002'])
        ->and(Incident::query()->count())->toBe(0);
});

it('refuses an agency user writing a maintenance order of another agency', function () {
    $this->actingAs($this->agentSfax);

    expect(fn () => p8Order($this->sousseVehicle, 'OR-2026-00003'))->toThrow(AgencyAccessException::class);
});

it('reserves amounts, completion and cancellation to the head office', function () {
    $inProgress = p8Order($this->sousseVehicle, 'OR-2026-00004', MaintenanceOrderStatus::InProgress);
    $done = p8Order($this->sousseVehicle, 'OR-2026-00005', MaintenanceOrderStatus::Done);

    foreach ([$this->superAdmin, $this->admin] as $user) {
        expect($user->can('view', $this->sousseOrder))->toBeTrue()
            ->and($user->can('setAmount', $this->sousseOrder))->toBeTrue()
            ->and($user->can('complete', $this->sousseOrder))->toBeFalse() // pas démarré
            ->and($user->can('complete', $inProgress))->toBeTrue()
            ->and($user->can('cancel', $inProgress))->toBeTrue()
            ->and($user->can('update', $done))->toBeFalse()
            ->and($user->can('cancel', $done))->toBeFalse()
            ->and($user->can('settle', $this->sousseIncident))->toBeTrue();
    }

    expect($this->agentSousse->can('complete', $inProgress))->toBeFalse();
});

it('keeps expenses and accounting exports away from agency users', function () {
    $file = ExportFile::query()->create([
        'export_period_id' => $this->period->id, 'journal' => AccountingJournal::Sales, 'format' => ExportFormat::Csv,
        'version' => 1, 'path' => 'exports/test.csv', 'sha256' => str_repeat('a', 64), 'rows_count' => 0, 'generated_at' => now(),
    ]);

    foreach ([$this->agentSfax, $this->agentSousse] as $agent) {
        expect($agent->can('viewAny', Expense::class))->toBeFalse()
            ->and($agent->can('create', Expense::class))->toBeFalse()
            ->and($agent->can('view', $this->expense))->toBeFalse()
            ->and($agent->can('viewAny', ExportPeriod::class))->toBeFalse()
            ->and($agent->can('close', $this->period))->toBeFalse()
            ->and($agent->can('download', $file))->toBeFalse();
    }

    foreach ([$this->superAdmin, $this->admin] as $user) {
        expect($user->can('create', Expense::class))->toBeTrue()
            ->and($user->can('update', $this->expense))->toBeFalse() // annulation, pas de modification (RG-17)
            ->and($user->can('cancel', $this->expense))->toBeTrue()
            ->and($user->can('delete', $this->expense))->toBeFalse()
            ->and($user->can('close', $this->period))->toBeTrue()
            ->and($user->can('download', $file))->toBeTrue();
    }

    $this->period->update(['status' => ExportPeriodStatus::Closed]);

    expect($this->superAdmin->can('reopen', $this->period))->toBeTrue()
        ->and($this->admin->can('reopen', $this->period))->toBeFalse()
        ->and($this->admin->can('close', $this->period))->toBeFalse();
});

it('never deletes a numbered maintenance order or incident', function () {
    expect($this->superAdmin->can('delete', $this->sousseOrder))->toBeFalse()
        ->and($this->superAdmin->can('delete', $this->sousseIncident))->toBeFalse()
        ->and(fn () => $this->sousseOrder->delete())->toThrow(NumberedDocumentException::class)
        ->and(fn () => $this->sousseIncident->delete())->toThrow(NumberedDocumentException::class);
});

it('creates at most one expense per maintenance order (D67)', function () {
    $order = p8Order($this->sousseVehicle, 'OR-2026-00006', MaintenanceOrderStatus::Done);
    p8Expense($this->sousseVehicle, ['maintenance_order_id' => $order->id]);

    expect(fn () => p8Expense($this->sousseVehicle, ['maintenance_order_id' => $order->id, 'document_number' => 'FA-119']))
        ->toThrow(QueryException::class)
        ->and($order->expense?->document_number)->toBe('FA-118');
});

it('keeps an export file unchanged once generated (E20)', function () {
    $file = ExportFile::query()->create([
        'export_period_id' => $this->period->id, 'journal' => AccountingJournal::Expenses, 'format' => ExportFormat::Xlsx,
        'version' => 1, 'path' => 'exports/test.xlsx', 'sha256' => str_repeat('b', 64), 'rows_count' => 3, 'generated_at' => now(),
    ]);

    $file->update(['is_closing_reference' => true]);

    expect($file->refresh()->is_closing_reference)->toBeTrue()
        ->and(fn () => $file->update(['sha256' => str_repeat('c', 64)]))->toThrow(LogicException::class)
        ->and(fn () => $file->delete())->toThrow(LogicException::class)
        ->and(fn () => ExportPeriod::query()->create(['month' => '2026-11-01', 'status' => ExportPeriodStatus::Open]))
        ->toThrow(QueryException::class);
});

it('links a maintenance plan to its vehicle and reads it like the vehicle', function () {
    $plan = MaintenancePlan::query()->create([
        'vehicle_id' => $this->sfaxVehicle->id, 'label' => 'Vidange', 'interval_km' => 10000, 'interval_months' => 12,
    ]);

    expect($this->agentSfax->can('view', $plan))->toBeTrue()
        ->and($this->agentSousse->can('view', $plan))->toBeFalse()
        ->and($this->agentSfax->can('update', $plan))->toBeFalse()
        ->and($this->admin->can('update', $plan))->toBeTrue()
        ->and($plan->refresh()->active)->toBeTrue();
});
