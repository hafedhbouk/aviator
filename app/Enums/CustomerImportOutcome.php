<?php

declare(strict_types=1);

namespace App\Enums;

/**
 * Résultat d'une ligne du fichier d'import (D63) : importée ; importée « à compléter »
 * (ni pièce ni permis, ne peut pas louer) ; doublon non importé ; ligne rejetée.
 */
enum CustomerImportOutcome: string
{
    case Imported = 'imported';
    case Incomplete = 'incomplete';
    case Duplicate = 'duplicate';
    case Rejected = 'rejected';

    public function label(): string
    {
        return match ($this) {
            self::Imported => 'Importée',
            self::Incomplete => 'Importée, à compléter',
            self::Duplicate => 'Doublon non importé',
            self::Rejected => 'Rejetée',
        };
    }

    /** La ligne crée un client. */
    public function creates(): bool
    {
        return $this === self::Imported || $this === self::Incomplete;
    }

    /** Traitement affiché dans le tableau des anomalies et dans le rapport. */
    public function treatment(): string
    {
        return match ($this) {
            self::Imported => 'Import',
            self::Incomplete => 'Import ; pièce ou permis à saisir avant toute location',
            self::Duplicate => 'Non importée (fiche existante conservée)',
            self::Rejected => 'Ligne rejetée : corrigez le fichier',
        };
    }
}
