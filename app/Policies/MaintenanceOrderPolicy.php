<?php

declare(strict_types=1);

namespace App\Policies;

use App\Enums\MaintenanceOrderStatus;
use App\Models\MaintenanceOrder;
use App\Models\User;
use App\Policies\Concerns\ChecksAgency;
use App\Policies\Concerns\ForbidsDeletingNumberedDocuments;
use App\Support\Authorization\Permission;

/**
 * Ordres de maintenance (G-02, D70) : l'utilisateur d'agence crée, démarre et suit les
 * interventions des véhicules de son agence ; montant, fin et annulation relèvent de
 * maintenance.manage (admin, super admin). Aucune suppression (document numéroté).
 */
class MaintenanceOrderPolicy
{
    use ChecksAgency;
    use ForbidsDeletingNumberedDocuments;

    public function viewAny(User $actor): bool
    {
        return $this->manages($actor) || $actor->authorizedAgencyIds() !== [];
    }

    public function view(User $actor, MaintenanceOrder $order): bool
    {
        return $this->manages($actor) || $this->withinAgency($actor, $order);
    }

    public function create(User $actor): bool
    {
        return $this->viewAny($actor);
    }

    /**
     * Description, fournisseur et dates d'une intervention non close.
     */
    public function update(User $actor, MaintenanceOrder $order): bool
    {
        return ! $this->isFinished($order) && $this->view($actor, $order);
    }

    public function start(User $actor, MaintenanceOrder $order): bool
    {
        return $order->status === MaintenanceOrderStatus::Planned && $this->view($actor, $order);
    }

    /**
     * Montant, justificatif et mois d'imputation : ils engagent la dépense (D70).
     */
    public function setAmount(User $actor, MaintenanceOrder $order): bool
    {
        return ! $this->isFinished($order) && $this->manages($actor);
    }

    public function complete(User $actor, MaintenanceOrder $order): bool
    {
        return $order->status === MaintenanceOrderStatus::InProgress && $this->manages($actor);
    }

    public function cancel(User $actor, MaintenanceOrder $order): bool
    {
        return ! $this->isFinished($order) && $this->manages($actor);
    }

    private function manages(User $actor): bool
    {
        return $actor->can(Permission::MaintenanceManage->value);
    }

    private function isFinished(MaintenanceOrder $order): bool
    {
        return in_array($order->status, [MaintenanceOrderStatus::Done, MaintenanceOrderStatus::Cancelled], true);
    }
}
