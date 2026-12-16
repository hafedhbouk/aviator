<?php

declare(strict_types=1);

namespace App\Policies;

use App\Models\SiteOffer;
use App\Models\User;
use App\Support\Authorization\Permission;

/**
 * Offres du moment du site public (D129) : super admin seul. Aucune suppression.
 */
class SiteOfferPolicy
{
    public function viewAny(User $actor): bool
    {
        return $actor->can(Permission::SettingsManage->value);
    }

    public function view(User $actor, SiteOffer $offer): bool
    {
        return $actor->can(Permission::SettingsManage->value);
    }

    public function create(User $actor): bool
    {
        return $actor->can(Permission::SettingsManage->value);
    }

    public function update(User $actor, SiteOffer $offer): bool
    {
        return $actor->can(Permission::SettingsManage->value);
    }

    public function delete(User $actor, SiteOffer $offer): bool
    {
        return false;
    }

    public function deleteAny(User $actor): bool
    {
        return false;
    }
}
