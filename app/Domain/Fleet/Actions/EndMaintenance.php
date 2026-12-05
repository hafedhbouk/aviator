<?php

declare(strict_types=1);

namespace App\Domain\Fleet\Actions;

use App\Domain\Fleet\Exceptions\FleetException;
use App\Domain\Fleet\VehicleStatusService;
use App\Enums\MaintenanceOrderStatus;
use App\Enums\VehicleStatus;
use App\Models\MaintenanceOrder;
use App\Models\User;
use App\Models\Vehicle;
use App\Support\Authorization\Permission;

/**
 * Fin d'intervention (D47) : ramène un véhicule « En maintenance » à « Disponible » quand
 * aucun ordre de maintenance n'est en cours (sinon, c'est la fin de l'ordre qui le fait,
 * D69). Réservée à l'admin et au super admin (`fleet.manage`), motif obligatoire,
 * transition journalisée par VehicleStatusService.
 */
final class EndMaintenance
{
    public const MIN_REASON_LENGTH = 5;

    public function __construct(private readonly VehicleStatusService $statuses) {}

    public function handle(Vehicle $vehicle, string $reason, User $actor): Vehicle
    {
        if (! $actor->hasPermissionTo(Permission::FleetManage->value) || ! $actor->can('update', $vehicle)) {
            throw FleetException::notAllowed('la fin d\'intervention');
        }

        $reason = trim($reason);

        if (mb_strlen($reason) < self::MIN_REASON_LENGTH) {
            throw FleetException::reasonRequired(self::MIN_REASON_LENGTH);
        }

        if ($vehicle->status !== VehicleStatus::Maintenance) {
            throw FleetException::notInMaintenance($vehicle->label());
        }

        $order = MaintenanceOrder::query()->withoutGlobalScopes()
            ->where('vehicle_id', $vehicle->id)
            ->where('status', MaintenanceOrderStatus::InProgress->value)
            ->first();

        if ($order !== null) {
            throw FleetException::maintenanceOrderInProgress($order->number);
        }

        return $this->statuses->transition($vehicle, VehicleStatus::Available, actor: $actor, reason: "Fin d'intervention : {$reason}");
    }
}
