<?php

declare(strict_types=1);

namespace App\Enums;

use App\Support\Ui\PresentsStatus;
use App\Support\Ui\Tone;

/**
 * Résultat de la recherche du contrat d'une amende (lot E6) d'après la date et l'heure de
 * l'infraction et la marge réglée autour des départs et des retours (Q136).
 */
enum FineMatchState: string implements PresentsStatus
{
    /** Un contrat en cours, loin d'un départ ou d'un retour. */
    case Found = 'found';
    /** Près d'un départ ou d'un retour : vérification demandée. */
    case ToCheck = 'to_check';
    /** Aucun contrat : l'amende revient à l'agence qui détenait le véhicule. */
    case OutOfRental = 'out_of_rental';

    public function label(): string
    {
        return match ($this) {
            self::Found => 'Contrat trouvé',
            self::ToCheck => 'À vérifier',
            self::OutOfRental => 'Hors location',
        };
    }

    public function glyph(): string
    {
        return match ($this) {
            self::Found => '✓',
            self::ToCheck => '▲',
            self::OutOfRental => '!',
        };
    }

    public function tone(): Tone
    {
        return match ($this) {
            self::Found => Tone::Success,
            self::ToCheck => Tone::Warning,
            self::OutOfRental => Tone::Neutral,
        };
    }
}
