<?php

declare(strict_types=1);

namespace App\Policies;

use App\Models\SiteTestimonial;
use App\Models\User;
use App\Support\Authorization\Permission;

/**
 * Avis clients du site public (D134) : super admin seul. Un avis se retire du site ; il ne
 * se supprime pas depuis l'écran.
 */
class SiteTestimonialPolicy
{
    public function viewAny(User $actor): bool
    {
        return $actor->can(Permission::SettingsManage->value);
    }

    public function view(User $actor, SiteTestimonial $testimonial): bool
    {
        return $actor->can(Permission::SettingsManage->value);
    }

    public function create(User $actor): bool
    {
        return $actor->can(Permission::SettingsManage->value);
    }

    public function update(User $actor, SiteTestimonial $testimonial): bool
    {
        return $actor->can(Permission::SettingsManage->value);
    }

    public function delete(User $actor, SiteTestimonial $testimonial): bool
    {
        return false;
    }

    public function deleteAny(User $actor): bool
    {
        return false;
    }
}
