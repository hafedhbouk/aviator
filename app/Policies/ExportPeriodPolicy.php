<?php

declare(strict_types=1);

namespace App\Policies;

use App\Enums\ExportPeriodStatus;
use App\Models\ExportPeriod;
use App\Models\User;
use App\Support\Authorization\Permission;

/**
 * Périodes d'export (H-06, RG-12, D70, D73) : journaux et clôture par l'admin et le
 * super admin (exports.accounting) ; réouverture par le super admin seul
 * (exports.reopen). Aucune suppression.
 */
class ExportPeriodPolicy
{
    public function viewAny(User $actor): bool
    {
        return $actor->can(Permission::ExportsAccounting->value);
    }

    public function view(User $actor, ExportPeriod $period): bool
    {
        return $actor->can(Permission::ExportsAccounting->value);
    }

    public function export(User $actor, ExportPeriod $period): bool
    {
        return $actor->can(Permission::ExportsAccounting->value);
    }

    public function close(User $actor, ExportPeriod $period): bool
    {
        return ! $period->isClosed() && $actor->can(Permission::ExportsAccounting->value);
    }

    public function reopen(User $actor, ExportPeriod $period): bool
    {
        return $period->status === ExportPeriodStatus::Closed && $actor->can(Permission::ExportsReopen->value);
    }

    public function delete(User $actor, ExportPeriod $period): bool
    {
        return false;
    }

    public function deleteAny(User $actor): bool
    {
        return false;
    }
}
