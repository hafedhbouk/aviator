<?php

declare(strict_types=1);

namespace App\Policies;

use App\Models\Complaint;
use App\Models\User;
use App\Support\Authorization\Permission;

/**
 * Réclamations (K-15, BO-CRM) : lues par tout profil qui voit les noms des clients (D13),
 * dans ses agences (RG-13, AgencyScope) ; traitées par App\Domain\Crm\Actions\UpdateComplaint
 * dans l'agence de la réclamation. Ouvertes depuis une interaction (RecordInteraction).
 * Aucune suppression : la réclamation reste au journal.
 */
class ComplaintPolicy
{
    public function viewAny(User $actor): bool
    {
        return $actor->is_active && $actor->hasPermissionTo(Permission::CustomersViewNames->value);
    }

    public function view(User $actor, Complaint $complaint): bool
    {
        return $this->viewAny($actor) && $actor->canActOnAgency($complaint->agency_id);
    }

    public function create(User $actor): bool
    {
        return false;
    }

    public function update(User $actor, Complaint $complaint): bool
    {
        return $this->view($actor, $complaint);
    }

    public function delete(User $actor, Complaint $complaint): bool
    {
        return false;
    }

    public function deleteAny(User $actor): bool
    {
        return false;
    }
}
