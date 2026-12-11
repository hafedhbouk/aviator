<?php

declare(strict_types=1);

namespace App\Enums;

/**
 * Type de données reprises de l'ancien système (phase 10, J-07, D95), dans l'ordre
 * d'import imposé : paramétrage et clients d'abord (hors de ce cadre : saisie, import
 * des clients D63), puis véhicules, financements, contrats en cours, cautions, impayés.
 * Modèles de colonnes : docs/reprise/modeles_fichiers.md.
 */
enum MigrationType: string
{
    case Vehicles = 'vehicles';
    case Financings = 'financings';
    case ActiveContracts = 'active_contracts';
    case Deposits = 'deposits';
    case Receivables = 'receivables';

    public function label(): string
    {
        return match ($this) {
            self::Vehicles => 'Véhicules',
            self::Financings => 'Financements (leasing, crédit)',
            self::ActiveContracts => 'Contrats en cours',
            self::Deposits => 'Cautions détenues',
            self::Receivables => 'Impayés (créances reprises)',
        };
    }

    /** Position dans l'ordre d'import (1 = premier). */
    public function position(): int
    {
        return match ($this) {
            self::Vehicles => 1,
            self::Financings => 2,
            self::ActiveContracts => 3,
            self::Deposits => 4,
            self::Receivables => 5,
        };
    }

    /** Fichier attendu, tel que nommé dans le modèle de colonnes. */
    public function fileName(): string
    {
        return match ($this) {
            self::Vehicles => 'vehicules.xlsx',
            self::Financings => 'financements.xlsx',
            self::ActiveContracts => 'contrats_en_cours.xlsx',
            self::Deposits => 'cautions.xlsx',
            self::Receivables => 'impayes.xlsx',
        };
    }

    /**
     * Types dans l'ordre d'import.
     *
     * @return list<self>
     */
    public static function ordered(): array
    {
        $cases = self::cases();
        usort($cases, fn (self $a, self $b): int => $a->position() <=> $b->position());

        return $cases;
    }
}
