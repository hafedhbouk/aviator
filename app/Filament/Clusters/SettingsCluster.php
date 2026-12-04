<?php

declare(strict_types=1);

namespace App\Filament\Clusters;

use App\Models\User;
use App\Support\Authorization\Role;
use BackedEnum;
use Filament\Clusters\Cluster;
use Filament\Pages\Enums\SubNavigationPosition;
use Filament\Support\Icons\Heroicon;

/**
 * Paramétrage (BO-Parametres, module A) : une seule entrée de menu, navigation des sections
 * à gauche (docs/ui/ecrans/17-statistiques-administration.md). Chaque section garde ses
 * propres droits (policies, canAccess) : le cluster ne fait que les regrouper.
 */
class SettingsCluster extends Cluster
{
    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedCog6Tooth;

    protected static ?string $navigationLabel = 'Paramétrage';

    protected static ?string $clusterBreadcrumb = 'Paramétrage';

    protected static ?string $slug = 'parametrage';

    protected static ?SubNavigationPosition $subNavigationPosition = SubNavigationPosition::Start;

    /**
     * Entrée de menu réservée au super admin et à l'admin du siège (03-navigation §2).
     * Les sections restent protégées une à une par leurs policies.
     */
    public static function isVisibleTo(?User $user): bool
    {
        return in_array($user?->profile(), [Role::SuperAdmin, Role::Admin], true)
            && static::canAccessClusteredComponents();
    }
}
