<?php

declare(strict_types=1);

namespace App\Policies;

use App\Enums\TransferStatus;
use App\Models\Transfer;
use App\Models\User;
use App\Policies\Concerns\ForbidsDeletingNumberedDocuments;
use App\Support\Authorization\Permission;

/**
 * Transferts entre agences (lot E7, Q138) : l'agence qui a besoin du véhicule demande ;
 * le super admin accorde (approbation, approvals.decide) ; l'agence de départ remet le
 * véhicule ; l'agence d'arrivée le reçoit. Le siège (fleet.manage) peut tout faire, sauf
 * accorder sans le super admin. Aucune suppression (document numéroté).
 */
class TransferPolicy
{
    use ForbidsDeletingNumberedDocuments;

    public function viewAny(User $actor): bool
    {
        return $this->manages($actor) || $actor->authorizedAgencyIds() !== [];
    }

    public function view(User $actor, Transfer $transfer): bool
    {
        return $this->manages($actor) || $actor->canActOnAgency($transfer->from_agency_id) || $actor->canActOnAgency($transfer->to_agency_id);
    }

    public function create(User $actor): bool
    {
        return $this->viewAny($actor);
    }

    /** Remise du véhicule au convoyeur : agence de départ. */
    public function depart(User $actor, Transfer $transfer): bool
    {
        return $transfer->status === TransferStatus::Approved && ($this->manages($actor) || $actor->canActOnAgency($transfer->from_agency_id));
    }

    /** Réception : agence d'arrivée. */
    public function receive(User $actor, Transfer $transfer): bool
    {
        return $transfer->status === TransferStatus::InTransit && ($this->manages($actor) || $actor->canActOnAgency($transfer->to_agency_id));
    }

    /** Annulation avant le départ : agence demandeuse ou siège. */
    public function cancel(User $actor, Transfer $transfer): bool
    {
        return in_array($transfer->status, [TransferStatus::Requested, TransferStatus::Approved], true)
            && ($this->manages($actor) || $actor->canActOnAgency($transfer->to_agency_id));
    }

    private function manages(User $actor): bool
    {
        return $actor->can(Permission::FleetManage->value);
    }
}
