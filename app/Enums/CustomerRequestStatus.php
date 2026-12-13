<?php

declare(strict_types=1);

namespace App\Enums;

use App\Support\Ui\PresentsStatus;
use App\Support\Ui\Tone;

/**
 * Suite d'une demande de l'espace client : ouverte, acceptée ou refusée par l'agence.
 */
enum CustomerRequestStatus: string implements PresentsStatus
{
    case Open = 'open';
    case Accepted = 'accepted';
    case Refused = 'refused';

    public function label(): string
    {
        return match ($this) {
            self::Open => 'Demandée',
            self::Accepted => 'Acceptée',
            self::Refused => 'Non acceptée',
        };
    }

    public function glyph(): string
    {
        return match ($this) {
            self::Open => '◷',
            self::Accepted => '●',
            self::Refused => '×',
        };
    }

    public function tone(): Tone
    {
        return match ($this) {
            self::Open => Tone::Info,
            self::Accepted => Tone::Success,
            self::Refused => Tone::Danger,
        };
    }
}
