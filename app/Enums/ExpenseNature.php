<?php

declare(strict_types=1);

namespace App\Enums;

/**
 * Nature d'une dépense (G-04, D67) : liste fermée, sans loyer de leasing ni mensualité de crédit,
 * comptés par les échéances de financement (RG-17, scénario 15). Péage et convoyage : frais d'un
 * transfert (C5e, Q155), sans règle fiscale propre (TVA recopiée de la pièce, D68).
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
    case Toll = 'toll';
    case Conveyance = 'conveyance';
    case UncoveredIncident = 'uncovered_incident';
    case Other = 'other';

    /**
     * Natures proposées à la saisie : « Péage » et « Convoyage » (frais d'un transfert, C5e)
     * seulement si le paramètre isolé les ajoute (TODO(Q155)).
     *
     * @return list<self>
     */
    public static function offered(): array
    {
        if ((bool) config('aviator.transfers.costs.toll_and_conveyance')) {
            return self::cases();
        }

        return array_values(array_filter(self::cases(), fn (self $nature): bool => ! in_array($nature, [self::Toll, self::Conveyance], true)));
    }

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
            self::Toll => 'Péage',
            self::Conveyance => 'Convoyage',
            self::UncoveredIncident => 'Sinistre non couvert',
            self::Other => 'Autres',
        };
    }
}
