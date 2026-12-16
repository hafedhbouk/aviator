<?php

declare(strict_types=1);

namespace App\Policies;

use App\Models\SitePage;
use App\Models\User;
use App\Support\Authorization\Permission;

/**
 * Pages du site public (D122, D127) : super admin seul. Ni création, ni suppression.
 */
class SitePagePolicy
{
    public function viewAny(User $actor): bool
    {
        return $actor->can(Permission::SettingsManage->value);
    }

    public function view(User $actor, SitePage $page): bool
    {
        return $actor->can(Permission::SettingsManage->value);
    }

    public function create(User $actor): bool
    {
        return false;
    }

    public function update(User $actor, SitePage $page): bool
    {
        return $actor->can(Permission::SettingsManage->value);
    }

    public function delete(User $actor, SitePage $page): bool
    {
        return false;
    }

    public function deleteAny(User $actor): bool
    {
        return false;
    }
}
