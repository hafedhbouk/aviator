<?php

declare(strict_types=1);

namespace App\Enums;

/**
 * Nature d'une demande de l'espace client à l'agence (D116).
 */
enum CustomerRequestType: string
{
    case Extension = 'extension';
    case Change = 'change';
    case Cancel = 'cancel';

    public function label(): string
    {
        return match ($this) {
            self::Extension => 'Prolongation',
            self::Change => 'Modification',
            self::Cancel => 'Annulation',
        };
    }
}
