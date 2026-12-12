<?php

declare(strict_types=1);

namespace App\Enums;

use App\Support\Ui\PresentsStatus;
use App\Support\Ui\Tone;

/**
 * Rattachement d'un compte en ligne à une fiche client existante (L-02, D112) : demandé
 * par le client, vérifié ou refusé par l'agence. « none » : aucune demande, la fiche est
 * créée à la première réservation.
 */
enum CustomerLinkStatus: string implements PresentsStatus
{
    case None = 'none';
    case Requested = 'requested';
    case Verified = 'verified';
    case Refused = 'refused';

    public function label(): string
    {
        return match ($this) {
            self::None => 'Aucune demande',
            self::Requested => 'En vérification',
            self::Verified => 'Vérifié',
            self::Refused => 'Refusé',
        };
    }

    public function glyph(): string
    {
        return match ($this) {
            self::None => '○',
            self::Requested => '◷',
            self::Verified => '✓',
            self::Refused => '✕',
        };
    }

    public function tone(): Tone
    {
        return match ($this) {
            self::None => Tone::Neutral,
            self::Requested => Tone::Info,
            self::Verified => Tone::Success,
            self::Refused => Tone::Danger,
        };
    }
}
