<?php

declare(strict_types=1);

namespace App\Domain\Maintenance\Actions;

use App\Domain\Maintenance\Exceptions\MaintenanceException;
use App\Domain\Maintenance\MaintenanceVehicleState;
use App\Domain\Maintenance\PlannedOrder;
use App\Enums\MaintenanceOrderStatus;
use App\Enums\VehicleStatus;
use App\Models\Contract;
use App\Models\MaintenanceOrder;
use App\Models\User;
use App\Models\Vehicle;
use App\Models\VehicleStatusLog;
use Illuminate\Support\Facades\DB;

/**
 * Ordre de réparation créé depuis une restitution (BO-Intervention, « créé depuis la
 * restitution du contrat ») : le retour a mis le véhicule « En maintenance » (D47) ;
 * l'ordre reprend cet état, en cours depuis l'heure du retour, avec le contrat en lien.
 * Un seul ordre par restitution ; aucun si une intervention est déjà en cours.
 */
final class OpenOrderFromReturn
{
    public function __construct(
        private readonly PlanMaintenanceOrder $plan,
        private readonly MaintenanceVehicleState $state,
    ) {}

    /**
     * @param  array<string, mixed>  $data  type, supplier_id, planned_end_at, description
     */
    public function handle(Contract $contract, array $data, User $actor): PlannedOrder
    {
        $vehicle = Vehicle::query()->withoutGlobalScopes()->findOrFail($contract->vehicle_id);
        $sentToRepair = $contract->returned_at !== null && VehicleStatusLog::query()
            ->where('vehicle_id', $vehicle->id)
            ->where('cause_type', $contract->getMorphClass())
            ->where('cause_id', $contract->id)
            ->where('to_status', VehicleStatus::Maintenance->value)
            ->exists();

        if (! $sentToRepair || $vehicle->status !== VehicleStatus::Maintenance
            || MaintenanceOrder::query()->withoutGlobalScopes()->where('contract_id', $contract->id)->exists()) {
            throw MaintenanceException::notFromReturn();
        }

        $current = MaintenanceOrder::query()->withoutGlobalScopes()
            ->where('vehicle_id', $vehicle->id)
            ->where('status', MaintenanceOrderStatus::InProgress->value)
            ->first();

        if ($current !== null) {
            throw MaintenanceException::alreadyInProgress($current->number);
        }

        $returnedAt = $contract->returned_at;

        return DB::transaction(function () use ($contract, $data, $actor, $vehicle, $returnedAt): PlannedOrder {
            $planned = $this->plan->handle([
                ...$data,
                'vehicle_id' => $vehicle->id,
                'planned_start_at' => $returnedAt->toDateTimeString(),
            ], $actor, $contract->id);

            $order = $planned->order;
            $order->fill(['status' => MaintenanceOrderStatus::InProgress, 'started_at' => $returnedAt])->save();

            return new PlannedOrder($order, $this->state->occupy($order));
        });
    }
}
