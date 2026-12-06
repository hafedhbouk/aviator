<?php

declare(strict_types=1);

namespace App\Enums;

use App\Support\Ui\PresentsStatus;
use App\Support\Ui\Tone;

/**
 * Statut d'un sinistre (G-06, BO-Maintenance) : ouvert, expertisé, indemnisé, clos (D76).
 */
enum IncidentStatus: string implements PresentsStatus
{
    case Open = 'open';
    case Assessed = 'assessed';
    case Indemnified = 'indemnified';
    case Closed = 'closed';

    public function label(): string
    {
        return match ($this) {
            self::Open => 'Sinistre ouvert',
            self::Assessed => 'Expertisé',
            self::Indemnified => 'Indemnisé',
            self::Closed => 'Clos',
        };
    }

    /**
     * Glyphe affiché avec le libellé (docs/ui/02-composants.md §2).
     */
    public function glyph(): string
    {
        return match ($this) {
            self::Open => '■',
            self::Assessed => '◆',
            self::Indemnified => '●',
            self::Closed => '●',
        };
    }

    public function tone(): Tone
    {
        return match ($this) {
            self::Open => Tone::Danger,
            self::Assessed => Tone::Info,
            self::Indemnified => Tone::Success,
            self::Closed => Tone::Neutral,
        };
    }
}
