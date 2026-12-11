<?php

declare(strict_types=1);

namespace App\Domain\Administration;

use App\Support\Authorization\Permission;
use App\Support\Authorization\Role;
use Spatie\Permission\Models\Role as RoleModel;

/**
 * Matrice « Rôles et permissions » de BO-Users (section 3.1 du cahier, D92) : lue dans les
 * permissions **réellement attribuées** aux rôles en base (spatie/laravel-permission), jamais
 * écrite à la main. Une ligne par permission, une colonne par profil.
 */
final class PermissionMatrix
{
    /**
     * @return list<array{permission: string, label: string, roles: array<string, bool>}>
     */
    public function rows(): array
    {
        $granted = [];

        foreach (Role::cases() as $role) {
            $model = RoleModel::query()->where('name', $role->value)->where('guard_name', (string) config('auth.defaults.guard', 'web'))->first();
            $granted[$role->value] = $model?->permissions()->pluck('name')->all() ?? [];
        }

        return array_map(fn (Permission $permission): array => [
            'permission' => $permission->value,
            'label' => $permission->label(),
            'roles' => array_combine(
                array_map(fn (Role $role): string => $role->value, Role::cases()),
                array_map(fn (Role $role): bool => in_array($permission->value, $granted[$role->value], true), Role::cases()),
            ),
        ], Permission::cases());
    }
}
