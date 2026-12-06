<?php

declare(strict_types=1);

namespace App\Policies;

use App\Enums\IncidentStatus;
use App\Models\Incident;
use App\Models\User;
use App\Policies\Concerns\ChecksAgency;
use App\Policies\Concerns\ForbidsDeletingNumberedDocuments;
use App\Support\Authorization\Permission;

/**
 * Sinistres (G-06, D70) : l'utilisateur d'agence déclare et complète un sinistre ouvert
 * des véhicules de son agence ; montants, suite de l'assureur et clôture relèvent de
 * maintenance.manage. Aucune suppression (document numéroté).
 */
class IncidentPolicy
{
    use ChecksAgency;
    use ForbidsDeletingNumberedDocuments;

    public function viewAny(User $actor): bool
    {
        return $this->manages($actor) || $actor->authorizedAgencyIds() !== [];
    }

    public function view(User $actor, Incident $incident): bool
    {
        return $this->manages($actor) || $this->withinAgency($actor, $incident);
    }

    public function create(User $actor): bool
    {
        return $this->viewAny($actor);
    }

    /**
     * Circonstances, tiers et constat d'un sinistre encore ouvert.
     */
    public function update(User $actor, Incident $incident): bool
    {
        return $incident->status === IncidentStatus::Open && $this->view($actor, $incident);
    }

    /**
     * Montants estimé et indemnisé, expertise, clôture.
     */
    public function settle(User $actor, Incident $incident): bool
    {
        return $incident->status !== IncidentStatus::Closed && $this->manages($actor);
    }

    private function manages(User $actor): bool
    {
        return $actor->can(Permission::MaintenanceManage->value);
    }
}
