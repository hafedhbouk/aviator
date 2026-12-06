<?php

declare(strict_types=1);

namespace App\Enums;

/**
 * Motif d'une mise à l'écart manuelle d'un véhicule (G-07) ; les interventions et les
 * sinistres portent leur propre période d'immobilisation.
 */
enum UnavailabilityReason: string
{
    case Maintenance = 'maintenance';
    case Incident = 'incident';
    case Administrative = 'administrative';
    case Other = 'other';

    public function label(): string
    {
        return match ($this) {
            self::Maintenance => 'Maintenance',
            self::Incident => 'Sinistre',
            self::Administrative => 'Démarche administrative',
            self::Other => 'Autre motif',
        };
    }
}
