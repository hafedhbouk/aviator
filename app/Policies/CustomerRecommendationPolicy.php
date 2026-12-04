<?php

declare(strict_types=1);

namespace App\Policies;

use App\Models\CustomerRecommendation;
use App\Models\User;
use App\Support\Authorization\Permission;

/**
 * Recommandations (BO-Recos, K-08 à K-11, RG-15, RG-16) : partagées entre les 4 agences,
 * lues par tout profil qui voit les noms des clients (D13). Saisie depuis la fiche du
 * client, par App\Domain\Crm\Actions\AddRecommendation (accès à la fiche, D60) ; ajout
 * seul : ni modification ni suppression. Les décisions passent par les approbations.
 */
class CustomerRecommendationPolicy
{
    public function viewAny(User $actor): bool
    {
        return $actor->is_active && $actor->hasPermissionTo(Permission::CustomersViewNames->value);
    }

    public function view(User $actor, CustomerRecommendation $recommendation): bool
    {
        return $this->viewAny($actor);
    }

    public function create(User $actor): bool
    {
        return false;
    }

    public function update(User $actor, CustomerRecommendation $recommendation): bool
    {
        return false;
    }

    public function delete(User $actor, CustomerRecommendation $recommendation): bool
    {
        return false;
    }

    public function deleteAny(User $actor): bool
    {
        return false;
    }
}
