<?php

declare(strict_types=1);

namespace App\Policies;

use App\Models\MaintenancePlan;
use App\Models\User;
use App\Support\Authorization\Permission;

/**
 * Plans d'entretien (G-01) : lus comme le véhicule ; écrits par maintenance.manage.
 * Aucune suppression : un plan se désactive.
 */
class MaintenancePlanPolicy
{
    public function viewAny(User $actor): bool
    {
        return $actor->can(Permission::MaintenanceManage->value) || $actor->authorizedAgencyIds() !== [];
    }

    public function view(User $actor, MaintenancePlan $plan): bool
    {
        $vehicle = $plan->vehicle;

        return $vehicle !== null && $actor->can('view', $vehicle);
    }

    public function create(User $actor): bool
    {
        return $actor->can(Permission::MaintenanceManage->value);
    }

    public function update(User $actor, MaintenancePlan $plan): bool
    {
        return $actor->can(Permission::MaintenanceManage->value);
    }

    public function delete(User $actor, MaintenancePlan $plan): bool
    {
        return false;
    }

    public function deleteAny(User $actor): bool
    {
        return false;
    }
}
