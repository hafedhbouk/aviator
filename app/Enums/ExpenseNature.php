<?php

declare(strict_types=1);

namespace App\Enums;

/**
 * Nature d'une dépense (G-04, D67) : liste fermée, sans loyer de leasing ni mensualité de crédit,
 * comptés par les échéances de financement (RG-17, scénario 15).
 */
enum ExpenseNature: string
{
    case Repair = 'repair';
    case Parts = 'parts';
    case Maintenance = 'maintenance';
    case TechnicalInspection = 'technical_inspection';
    case Insurance = 'insurance';
    case RoadTax = 'road_tax';
    case Fuel = 'fuel';
    case UncoveredIncident = 'uncovered_incident';
    case Other = 'other';

    public function label(): string
    {
        return match ($this) {
            self::Repair => 'Réparations',
            self::Parts => 'Pièces',
            self::Maintenance => 'Entretiens',
            self::TechnicalInspection => 'Contrôle technique',
            self::Insurance => 'Assurance',
            self::RoadTax => 'Vignette',
            self::Fuel => 'Carburant',
            self::UncoveredIncident => 'Sinistre non couvert',
            self::Other => 'Autres',
        };
    }
}
