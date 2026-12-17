<?php

declare(strict_types=1);

namespace App\Enums;

use App\Support\Ui\PresentsStatus;
use App\Support\Ui\Tone;

/**
 * État d'une offre du moment (D129), déduit de sa publication et de ses dates : une offre
 * terminée quitte le site d'elle-même.
 */
enum SiteOfferStatus: string implements PresentsStatus
{
    case Draft = 'draft';
    case Scheduled = 'scheduled';
    case Live = 'live';
    case Ended = 'ended';

    public function label(): string
    {
        return match ($this) {
            self::Draft => 'Non publiée',
            self::Scheduled => 'Programmée',
            self::Live => 'En ligne',
            self::Ended => 'Terminée',
        };
    }

    public function glyph(): string
    {
        return match ($this) {
            self::Draft => '○',
            self::Scheduled => '◷',
            self::Live => '●',
            self::Ended => '■',
        };
    }

    public function tone(): Tone
    {
        return match ($this) {
            self::Draft => Tone::Neutral,
            self::Scheduled => Tone::Info,
            self::Live => Tone::Success,
            self::Ended => Tone::Dark,
        };
    }
}
