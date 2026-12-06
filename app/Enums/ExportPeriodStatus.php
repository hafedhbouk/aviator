<?php

declare(strict_types=1);

namespace App\Enums;

use App\Support\Ui\PresentsStatus;
use App\Support\Ui\Tone;

/**
 * État d'une période d'export (H-06, RG-12, D73) : ouverte, exportée (au moins un journal
 * généré), clôturée (plus aucune écriture datée du mois).
 */
enum ExportPeriodStatus: string implements PresentsStatus
{
    case Open = 'open';
    case Exported = 'exported';
    case Closed = 'closed';

    public function label(): string
    {
        return match ($this) {
            self::Open => 'Période ouverte',
            self::Exported => 'Exportée',
            self::Closed => 'Clôturée',
        };
    }

    /**
     * Glyphe affiché avec le libellé (docs/ui/02-composants.md §2).
     */
    public function glyph(): string
    {
        return match ($this) {
            self::Open => '●',
            self::Exported => '◆',
            self::Closed => '■',
        };
    }

    public function tone(): Tone
    {
        return match ($this) {
            self::Open => Tone::Success,
            self::Exported => Tone::Info,
            self::Closed => Tone::Dark,
        };
    }
}
