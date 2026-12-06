<?php

declare(strict_types=1);

namespace App\Domain\Maintenance\Actions;

use App\Domain\Maintenance\Exceptions\MaintenanceException;
use App\Domain\Maintenance\MaintenanceVehicleState;
use App\Domain\Maintenance\PlannedOrder;
use App\Enums\MaintenanceOrderStatus;
use App\Enums\VehicleStatus;
use App\Models\MaintenanceOrder;
use App\Models\User;
use App\Models\Vehicle;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * Démarre une intervention (G-03, D69) : véhicule « En maintenance », non réservable ;
 * l'occupation commence maintenant si le démarrage est en avance. Refusé sur un
 * véhicule loué : l'intervention attend son retour.
 */
final class StartMaintenanceOrder
{
    public function __construct(private readonly MaintenanceVehicleState $state) {}

    public function handle(MaintenanceOrder $order, User $actor): PlannedOrder
    {
        return DB::transaction(function () use ($order, $actor): PlannedOrder {
            $locked = MaintenanceOrder::query()->withoutGlobalScopes()->lockForUpdate()->findOrFail($order->id);

            if (! $actor->can('start', $locked)) {
                throw $locked->status === MaintenanceOrderStatus::Planned
                    ? MaintenanceException::notAllowed('démarrage de l\'intervention')
                    : MaintenanceException::invalidStatus($locked->status->label(), 'démarrage');
            }

            $vehicle = Vehicle::query()->withoutGlobalScopes()->findOrFail($locked->vehicle_id);

            if ($vehicle->status === VehicleStatus::Rented) {
                throw MaintenanceException::vehicleRented($vehicle->label());
            }

            $now = CarbonImmutable::now();
            $locked->fill([
                'status' => MaintenanceOrderStatus::InProgress,
                'started_at' => $now,
                'planned_end_at' => $locked->planned_end_at->greaterThan($now) ? $locked->planned_end_at : $now->addHour(),
            ])->save();

            $overlapping = $this->state->occupy($locked);
            $this->state->enterMaintenance($locked, $actor);
            $order->setRawAttributes($locked->getAttributes(), true);

            return new PlannedOrder($locked, $overlapping);
        });
    }
}
