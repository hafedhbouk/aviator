<?php

declare(strict_types=1);

namespace App\Enums;

/**
 * État d'un import de clients (K-06, D63) : simulé (aucun client écrit), en cours
 * (paquets de lignes, reprenable), terminé.
 */
enum CustomerImportStatus: string
{
    case Simulated = 'simulated';
    case Importing = 'importing';
    case Imported = 'imported';

    public function label(): string
    {
        return match ($this) {
            self::Simulated => 'Simulé',
            self::Importing => 'En cours',
            self::Imported => 'Importé',
        };
    }
}
