<?php

declare(strict_types=1);

namespace App\Policies;

use App\Domain\Crm\CustomerSegments;
use App\Models\CustomerFollowUp;
use App\Models\User;
use App\Support\Authorization\Permission;

/**
 * Rappels de suivi (K-17, BO-CRM) : chacun voit et coche les rappels qui lui sont assignés
 * et ceux qu'il a créés ; le super admin, qui détient le carnet et les segments (RG-14, D15),
 * les voit tous. Créés par App\Domain\Crm\Actions\ScheduleFollowUp ; aucune suppression.
 */
class CustomerFollowUpPolicy
{
    public function viewAny(User $actor): bool
    {
        return $actor->is_active && $actor->hasPermissionTo(Permission::CustomersViewNames->value);
    }

    public function view(User $actor, CustomerFollowUp $followUp): bool
    {
        return $this->viewAny($actor)
            && ($followUp->assigned_to === $actor->id || $followUp->created_by === $actor->id || self::seesAll($actor));
    }

    public function create(User $actor): bool
    {
        return false;
    }

    public function update(User $actor, CustomerFollowUp $followUp): bool
    {
        return $this->view($actor, $followUp);
    }

    public function delete(User $actor, CustomerFollowUp $followUp): bool
    {
        return false;
    }

    public function deleteAny(User $actor): bool
    {
        return false;
    }

    public static function seesAll(User $actor): bool
    {
        return CustomerSegments::allowed($actor);
    }
}
