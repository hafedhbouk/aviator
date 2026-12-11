<?php

declare(strict_types=1);

namespace App\Domain\Statistics;

use App\Models\User;
use App\Support\Authorization\Permission;

/**
 * Onglets de la page « Statistiques » (fiche UI 17, D83). Statistiques complètes pour le
 * super admin et l'admin du siège ; l'utilisateur d'agence n'a que « Activité et
 * agences », limité à ses agences. Un onglet non autorisé est absent ET refusé (403).
 */
enum StatisticsTab: string
{
    case Profitability = 'rentabilite';
    case Activity = 'activite';
    case Charges = 'charges';
    case Customers = 'clients';

    public function label(): string
    {
        return match ($this) {
            self::Profitability => 'Rentabilité',
            self::Activity => 'Activité et agences',
            self::Charges => 'Charges et leasing',
            self::Customers => 'Clients et risques',
        };
    }

    /**
     * Onglets ouverts à l'utilisateur, dans l'ordre de la maquette.
     *
     * @return list<self>
     */
    public static function available(User $user): array
    {
        if ($user->checkPermissionTo(Permission::StatisticsView->value)) {
            return self::cases();
        }

        return $user->checkPermissionTo(Permission::StatisticsAgency->value) ? [self::Activity] : [];
    }

    public function allows(User $user): bool
    {
        return in_array($this, self::available($user), true);
    }
}
