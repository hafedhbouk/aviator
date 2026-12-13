<?php

declare(strict_types=1);

namespace App\Enums;

/**
 * Nature d'une demande de l'espace client à l'agence (D116) ; rattachement d'un compte à une
 * fiche existante (L-02, D112).
 */
enum CustomerRequestType: string
{
    case Extension = 'extension';
    case Change = 'change';
    case Cancel = 'cancel';
    case Link = 'link';

    public function label(): string
    {
        return match ($this) {
            self::Extension => 'Prolongation',
            self::Change => 'Modification',
            self::Cancel => 'Annulation',
            self::Link => 'Rattachement',
        };
    }
}
