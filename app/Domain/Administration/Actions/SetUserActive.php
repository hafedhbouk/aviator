<?php

declare(strict_types=1);

namespace App\Domain\Administration\Actions;

use App\Domain\Administration\Exceptions\UserManagementException;
use App\Models\User;
use App\Support\Auth\SessionRevoker;
use App\Support\Authorization\Permission;
use App\Support\Authorization\Role;
use Illuminate\Support\Facades\DB;

/**
 * « Désactiver » et « Réactiver » de BO-Users (J-01, D92) : un compte n'est jamais supprimé.
 * Super admin seul ; ni soi-même, ni un super admin (géré par la console, Q2). La
 * désactivation coupe toutes les sessions ; chaque changement est journalisé (`security`).
 */
final class SetUserActive
{
    public function __construct(private readonly SessionRevoker $sessions) {}

    public function handle(User $user, bool $active, User $actor): User
    {
        if (! $actor->can(Permission::UsersManage->value)) {
            throw UserManagementException::notAllowed();
        }

        if ($user->hasProfile(Role::SuperAdmin)) {
            throw UserManagementException::superAdminManagedFromConsole();
        }

        if (! $active && $user->is($actor)) {
            throw UserManagementException::cannotDeactivateSelf();
        }

        if ($user->is_active === $active) {
            return $user;
        }

        return DB::transaction(function () use ($user, $active, $actor): User {
            $user->forceFill(['is_active' => $active])->save();

            if ($active) {
                activity('security')->causedBy($actor)->performedOn($user)
                    ->event('user_reactivated')
                    ->log('Compte réactivé');

                return $user;
            }

            $revoked = $this->sessions->revokeAll($user);

            activity('security')->causedBy($actor)->performedOn($user)
                ->event('user_deactivated')
                ->withProperties(['revoked_sessions' => $revoked])
                ->log('Compte désactivé, sessions coupées');

            return $user;
        });
    }
}
