<?php

declare(strict_types=1);

namespace App\Policies;

use App\Models\User;
use App\Models\VehicleUnavailability;
use App\Policies\Concerns\ChecksAgency;
use App\Support\Authorization\Permission;

/**
 * Mises à l'écart manuelles (G-07) : lues dans la portée de l'agence ; créées et levées
 * par maintenance.manage. Aucune suppression (historique des immobilisations).
 */
class VehicleUnavailabilityPolicy
{
    use ChecksAgency;

    public function viewAny(User $actor): bool
    {
        return $actor->can(Permission::MaintenanceManage->value) || $actor->authorizedAgencyIds() !== [];
    }

    public function view(User $actor, VehicleUnavailability $unavailability): bool
    {
        return $actor->can(Permission::MaintenanceManage->value) || $this->withinAgency($actor, $unavailability);
    }

    public function create(User $actor): bool
    {
        return $actor->can(Permission::MaintenanceManage->value);
    }

    public function update(User $actor, VehicleUnavailability $unavailability): bool
    {
        return $actor->can(Permission::MaintenanceManage->value);
    }

    public function delete(User $actor, VehicleUnavailability $unavailability): bool
    {
        return false;
    }

    public function deleteAny(User $actor): bool
    {
        return false;
    }
}
