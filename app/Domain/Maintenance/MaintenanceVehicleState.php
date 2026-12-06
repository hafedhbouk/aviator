<?php

declare(strict_types=1);

namespace App\Domain\Maintenance;

use App\Domain\Availability\BlockRegistry;
use App\Domain\Availability\Period;
use App\Domain\Fleet\ReservedStatusSync;
use App\Domain\Fleet\VehicleStatusService;
use App\Enums\MaintenanceOrderStatus;
use App\Enums\VehicleStatus;
use App\Models\MaintenanceOrder;
use App\Models\User;
use App\Models\Vehicle;
use App\Models\VehicleBlock;

/**
 * Effet d'une intervention sur le véhicule (G-03, D69) : occupation dans le planning du
 * début à la fin prévue, statut « En maintenance » pendant l'intervention, retour à
 * « Disponible » quand plus aucune intervention n'est en cours sur le véhicule, ou à
 * « Indisponible » si un sinistre ou une mise à l'écart reste ouvert.
 */
final class MaintenanceVehicleState
{
    public function __construct(
        private readonly BlockRegistry $blocks,
        private readonly VehicleStatusService $statuses,
        private readonly ReservedStatusSync $reserved,
    ) {}

    /**
     * @return list<VehicleBlock> occupations chevauchées (réservations à réaffecter)
     */
    public function occupy(MaintenanceOrder $order): array
    {
        $start = $order->started_at ?? $order->planned_start_at;

        return $this->blocks->occupyOverriding($order->vehicle_id, new Period($start, $order->planned_end_at), $order, $order->agency_id);
    }

    public function enterMaintenance(MaintenanceOrder $order, User $actor): void
    {
        $vehicle = Vehicle::query()->withoutGlobalScopes()->findOrFail($order->vehicle_id);

        $this->statuses->transition($vehicle, VehicleStatus::Maintenance, cause: $order, actor: $actor, reason: "Intervention {$order->number}");
    }

    /**
     * Libère l'occupation ; le véhicule redevient « Disponible » s'il était en maintenance
     * et qu'aucune autre intervention n'est en cours.
     */
    public function leave(MaintenanceOrder $order, User $actor, string $reason): void
    {
        $this->blocks->release($order);

        $vehicle = Vehicle::query()->withoutGlobalScopes()->findOrFail($order->vehicle_id);
        $otherInProgress = MaintenanceOrder::query()->withoutGlobalScopes()
            ->where('vehicle_id', $order->vehicle_id)
            ->whereKeyNot($order->id)
            ->where('status', MaintenanceOrderStatus::InProgress->value)
            ->exists();

        if ($vehicle->status === VehicleStatus::Maintenance && ! $otherInProgress) {
            $this->leaveMaintenance($vehicle, $actor, $reason, $order);
        }
    }

    /**
     * Sortie de maintenance : « Indisponible » si un sinistre ou une mise à l'écart reste
     * ouvert (G-06, G-07), sinon « Disponible ».
     */
    public function leaveMaintenance(Vehicle $vehicle, User $actor, string $reason, ?MaintenanceOrder $order = null): Vehicle
    {
        $cause = ImmobilisationState::openCause($vehicle->id);

        if ($cause !== null) {
            return $this->statuses->transition($vehicle, VehicleStatus::Unavailable, cause: $cause, actor: $actor, reason: $reason);
        }

        $vehicle = $this->statuses->transition($vehicle, VehicleStatus::Available, cause: $order, actor: $actor, reason: $reason);
        // Départ proche : « Réservé » tout de suite, sans attendre la synchronisation horaire.
        $this->reserved->sync($vehicle);

        return $vehicle->refresh();
    }
}
