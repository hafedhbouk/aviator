<?php

declare(strict_types=1);

namespace App\Policies;

use App\Models\CustomerInteraction;
use App\Models\User;
use App\Support\Authorization\Permission;

/**
 * Journal des interactions (K-14) : lu sur la fiche du client par tout profil qui voit les
 * noms des clients (D13), dans ses agences (RG-13, AgencyScope). Saisie par
 * App\Domain\Crm\Actions\RecordInteraction (accès à la fiche, D60) ; suite donnée
 * complétée dans l'agence de l'interaction. Aucune suppression.
 */
class CustomerInteractionPolicy
{
    public function viewAny(User $actor): bool
    {
        return $actor->is_active && $actor->hasPermissionTo(Permission::CustomersViewNames->value);
    }

    public function view(User $actor, CustomerInteraction $interaction): bool
    {
        return $this->viewAny($actor) && $actor->canActOnAgency($interaction->agency_id);
    }

    public function create(User $actor): bool
    {
        return false;
    }

    public function update(User $actor, CustomerInteraction $interaction): bool
    {
        return $this->view($actor, $interaction);
    }

    public function delete(User $actor, CustomerInteraction $interaction): bool
    {
        return false;
    }

    public function deleteAny(User $actor): bool
    {
        return false;
    }
}
