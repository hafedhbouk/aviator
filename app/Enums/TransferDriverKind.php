<?php

declare(strict_types=1);

namespace App\Enums;

/**
 * Convoyeur d'un transfert (lot E7, Q138) : un salarié d'Aviator ou un prestataire, au choix.
 */
enum TransferDriverKind: string
{
    case Employee = 'employee';
    case Contractor = 'contractor';

    public function label(): string
    {
        return match ($this) {
            self::Employee => 'Salarié d\'Aviator',
            self::Contractor => 'Prestataire',
        };
    }
}
