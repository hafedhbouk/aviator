<?php

declare(strict_types=1);

namespace App\Enums;

/**
 * Type d'un ordre de maintenance (G-01, G-02) : entretien préventif, réparation, contrôle technique.
 */
enum MaintenanceType: string
{
    case Preventive = 'preventive';
    case Repair = 'repair';
    case Inspection = 'inspection';

    public function label(): string
    {
        return match ($this) {
            self::Preventive => 'Entretien',
            self::Repair => 'Réparation',
            self::Inspection => 'Contrôle technique',
        };
    }
}
