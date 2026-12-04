<?php

declare(strict_types=1);

namespace App\Domain\Crm;

use App\Models\User;
use App\Support\Authorization\Permission;
use Illuminate\Database\Eloquent\Collection;

/**
 * Responsables possibles d'une réclamation (K-15) : utilisateurs actifs qui voient les
 * noms des clients et peuvent agir sur l'agence de la réclamation (RG-13) ; le super admin
 * et l'admin pour toutes les agences.
 */
final class ComplaintAssignees
{
    /**
     * @return Collection<int, User>
     */
    public function for(int $agencyId): Collection
    {
        return User::query()->where('is_active', true)->orderBy('name')->get()
            ->filter(fn (User $user): bool => $this->canHandle($user, $agencyId))
            ->values();
    }

    public function canHandle(User $user, int $agencyId): bool
    {
        return $user->is_active
            && $user->checkPermissionTo(Permission::CustomersViewNames->value)
            && $user->canActOnAgency($agencyId);
    }

    /**
     * @return array<int, string> identifiant => nom, pour un choix dans un formulaire
     */
    public function options(int $agencyId): array
    {
        return $this->for($agencyId)->mapWithKeys(fn (User $user): array => [$user->id => $user->name])->all();
    }
}
