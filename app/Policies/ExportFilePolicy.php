<?php

declare(strict_types=1);

namespace App\Policies;

use App\Models\ExportFile;
use App\Models\User;
use App\Support\Authorization\Permission;

/**
 * Fichiers d'export (D74, D75) : consultés et téléchargés par l'admin et le super admin ;
 * jamais modifiés ni supprimés.
 */
class ExportFilePolicy
{
    public function viewAny(User $actor): bool
    {
        return $actor->can(Permission::ExportsAccounting->value);
    }

    public function view(User $actor, ExportFile $file): bool
    {
        return $actor->can(Permission::ExportsAccounting->value);
    }

    public function download(User $actor, ExportFile $file): bool
    {
        return $actor->can(Permission::ExportsAccounting->value);
    }

    public function update(User $actor, ExportFile $file): bool
    {
        return false;
    }

    public function delete(User $actor, ExportFile $file): bool
    {
        return false;
    }

    public function deleteAny(User $actor): bool
    {
        return false;
    }
}
