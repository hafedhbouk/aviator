<?php

declare(strict_types=1);

namespace App\Domain\Maintenance\Actions;

use App\Domain\Maintenance\Exceptions\MaintenanceException;
use App\Domain\Maintenance\MaintenanceVehicleState;
use App\Domain\Maintenance\PlannedOrder;
use App\Enums\MaintenanceOrderStatus;
use App\Enums\MaintenanceType;
use App\Enums\VehicleStatus;
use App\Models\MaintenanceOrder;
use App\Models\MaintenancePlan;
use App\Models\Supplier;
use App\Models\User;
use App\Models\Vehicle;
use App\Support\Sequences\SequenceAllocator;
use App\Support\Sequences\SequenceDefinition;
use App\Support\Sequences\SequencePeriod;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;

/**
 * Crée un ordre de maintenance (G-02, BO-Intervention) : véhicule visible par l'auteur,
 * agence de localisation du véhicule (RG-13), fournisseur actif, dates cohérentes.
 * L'intervention occupe le véhicule dans le planning dès sa planification (G-03, D69) ;
 * les réservations chevauchées sont renvoyées pour réaffectation, jamais déplacées.
 */
final class PlanMaintenanceOrder
{
    public const SEQUENCE_PREFIX = 'OR';

    public const MIN_DESCRIPTION_LENGTH = 5;

    public function __construct(
        private readonly SequenceAllocator $sequences,
        private readonly MaintenanceVehicleState $state,
    ) {}

    public static function sequence(): SequenceDefinition
    {
        return new SequenceDefinition(self::SEQUENCE_PREFIX, SequencePeriod::Year, 5);
    }

    /**
     * @param  array<string, mixed>  $data  vehicle_id, type, supplier_id, planned_start_at, planned_end_at, description,
     *                                      maintenance_plan_id
     */
    public function handle(array $data, User $actor, ?int $contractId = null): PlannedOrder
    {
        $values = $this->validate($data);
        $vehicle = Vehicle::query()->withoutGlobalScopes()->findOrFail($values['vehicle_id']);

        if (! $actor->can('create', MaintenanceOrder::class) || ! $actor->can('view', $vehicle)) {
            throw MaintenanceException::notAllowed('intervention sur ce véhicule');
        }

        if ($vehicle->status === VehicleStatus::Retired) {
            throw MaintenanceException::vehicleRetired($vehicle->label());
        }

        return DB::transaction(function () use ($values, $vehicle, $actor, $contractId): PlannedOrder {
            if ($values['maintenance_plan_id'] !== null) {
                $this->checkPlan($values['maintenance_plan_id'], $vehicle, $values['type']);
            }

            $order = MaintenanceOrder::query()->create([
                'number' => $this->sequences->next(self::sequence()),
                'vehicle_id' => $vehicle->id,
                'agency_id' => $vehicle->current_agency_id,
                'type' => $values['type'],
                'supplier_id' => $values['supplier_id'],
                'maintenance_plan_id' => $values['maintenance_plan_id'],
                'contract_id' => $contractId,
                'planned_start_at' => $values['planned_start_at'],
                'planned_end_at' => $values['planned_end_at'],
                'status' => MaintenanceOrderStatus::Planned,
                'description' => $values['description'],
                'created_by' => $actor->id,
            ]);

            return new PlannedOrder($order, $this->state->occupy($order));
        });
    }

    /**
     * Intervention depuis une échéance (G-01, D77) : plan actif du même véhicule, type
     * « Entretien », et une seule intervention ouverte par plan (verrou du plan).
     */
    private function checkPlan(int $planId, Vehicle $vehicle, MaintenanceType $type): void
    {
        $plan = MaintenancePlan::query()->lockForUpdate()->find($planId);

        if ($plan === null || $plan->vehicle_id !== $vehicle->id || ! $plan->active) {
            throw MaintenanceException::planMismatch();
        }

        if ($type !== MaintenanceType::Preventive) {
            throw MaintenanceException::planNeedsPreventive();
        }

        $open = MaintenanceOrder::query()->withoutGlobalScopes()
            ->where('maintenance_plan_id', $plan->id)
            ->whereIn('status', [MaintenanceOrderStatus::Planned->value, MaintenanceOrderStatus::InProgress->value])
            ->value('number');

        if ($open !== null) {
            throw MaintenanceException::planAlreadyScheduled((string) $open);
        }
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array{vehicle_id: int, type: MaintenanceType, supplier_id: int|null, maintenance_plan_id: int|null, planned_start_at: CarbonImmutable, planned_end_at: CarbonImmutable, description: string}
     */
    public static function validate(array $data, bool $withVehicle = true): array
    {
        $validated = Validator::make($data, [
            'vehicle_id' => $withVehicle ? ['required', 'integer', 'exists:vehicles,id'] : ['nullable'],
            'type' => ['required', Rule::enum(MaintenanceType::class)],
            'supplier_id' => ['nullable', 'integer', 'exists:suppliers,id'],
            'maintenance_plan_id' => ['nullable', 'integer', 'exists:maintenance_plans,id'],
            'planned_start_at' => ['required', 'date'],
            'planned_end_at' => ['required', 'date'],
            'description' => ['required', 'string', 'min:'.self::MIN_DESCRIPTION_LENGTH, 'max:5000'],
        ], [], [
            'vehicle_id' => 'véhicule', 'type' => 'type', 'supplier_id' => 'fournisseur',
            'planned_start_at' => 'début', 'planned_end_at' => 'fin prévue', 'description' => 'description',
        ])->validate();

        $start = CarbonImmutable::parse((string) $validated['planned_start_at']);
        $end = CarbonImmutable::parse((string) $validated['planned_end_at']);

        if (! $end->greaterThan($start)) {
            throw MaintenanceException::invalidPeriod();
        }

        $supplierId = isset($validated['supplier_id']) && $validated['supplier_id'] !== '' ? (int) $validated['supplier_id'] : null;

        if ($supplierId !== null && ! Supplier::query()->whereKey($supplierId)->where('is_active', true)->exists()) {
            throw MaintenanceException::inactiveSupplier();
        }

        return [
            'vehicle_id' => (int) ($validated['vehicle_id'] ?? 0),
            'type' => MaintenanceType::from((string) $validated['type']),
            'supplier_id' => $supplierId,
            'maintenance_plan_id' => isset($validated['maintenance_plan_id']) && $validated['maintenance_plan_id'] !== '' ? (int) $validated['maintenance_plan_id'] : null,
            'planned_start_at' => $start,
            'planned_end_at' => $end,
            'description' => trim((string) $validated['description']),
        ];
    }
}
