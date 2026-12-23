<?php

declare(strict_types=1);

namespace App\Policies;

use App\Models\Fine;
use App\Models\User;
use App\Policies\Concerns\ChecksAgency;
use App\Policies\Concerns\ForbidsDeletingNumberedDocuments;
use App\Support\Authorization\Permission;

/**
 * Amendes (avenant « Évolutions du parc », lot E6) : l'avis arrive au siège, qui le saisit,
 * décide et note le paiement (fleet.manage) ; l'utilisateur d'agence lit les amendes de ses
 * agences. Aucune suppression (document numéroté).
 */
class FinePolicy
{
    use ChecksAgency;
    use ForbidsDeletingNumberedDocuments;

    public function viewAny(User $actor): bool
    {
        return $this->manages($actor) || $actor->authorizedAgencyIds() !== [];
    }

    public function view(User $actor, Fine $fine): bool
    {
        return $this->manages($actor) || $this->withinAgency($actor, $fine);
    }

    public function create(User $actor): bool
    {
        return $this->manages($actor);
    }

    /** Décision, rattachement au contrat et paiement. */
    public function update(User $actor, Fine $fine): bool
    {
        return $this->manages($actor);
    }

    private function manages(User $actor): bool
    {
        return $actor->can(Permission::FleetManage->value);
    }
}
