<?php

declare(strict_types=1);

namespace App\Enums;

use Filament\Support\Icons\Heroicon;

/**
 * Icône d'une carte de la page « Nos services » (lot R5), choisie par le super admin dans
 * cette liste fixe : aucune image ni police d'icônes extérieure.
 */
enum ServiceIcon: string
{
    case Calendar = 'calendar';
    case Driver = 'driver';
    case Plane = 'plane';
    case Delivery = 'delivery';
    case Gearbox = 'gearbox';
    case Seats = 'seats';
    case Van = 'van';
    case OffRoad = 'off-road';
    case Premium = 'premium';
    case Business = 'business';
    case Options = 'options';
    case Key = 'key';

    public function label(): string
    {
        return match ($this) {
            self::Calendar => 'Calendrier (longue durée)',
            self::Driver => 'Personne (chauffeur)',
            self::Plane => 'Avion (transfert)',
            self::Delivery => 'Repère (livraison)',
            self::Gearbox => 'Réglages (boîte automatique)',
            self::Seats => 'Groupe (7 à 9 places)',
            self::Van => 'Camion (utilitaire)',
            self::OffRoad => 'Carte (4 × 4)',
            self::Premium => 'Étoile (haut de gamme)',
            self::Business => 'Immeuble (entreprises)',
            self::Options => 'Bouclier (options)',
            self::Key => 'Clé (location)',
        };
    }

    public function heroicon(): Heroicon
    {
        return match ($this) {
            self::Calendar => Heroicon::OutlinedCalendarDays,
            self::Driver => Heroicon::OutlinedUser,
            self::Plane => Heroicon::OutlinedPaperAirplane,
            self::Delivery => Heroicon::OutlinedMapPin,
            self::Gearbox => Heroicon::OutlinedCog6Tooth,
            self::Seats => Heroicon::OutlinedUserGroup,
            self::Van => Heroicon::OutlinedTruck,
            self::OffRoad => Heroicon::OutlinedMap,
            self::Premium => Heroicon::OutlinedStar,
            self::Business => Heroicon::OutlinedBuildingOffice2,
            self::Options => Heroicon::OutlinedShieldCheck,
            self::Key => Heroicon::OutlinedKey,
        };
    }

    /**
     * @return array<string, string>
     */
    public static function options(): array
    {
        $options = [];

        foreach (self::cases() as $case) {
            $options[$case->value] = $case->label();
        }

        return $options;
    }
}
