<?php

declare(strict_types=1);

namespace App\Enums;

use App\Support\Ui\PresentsStatus;
use App\Support\Ui\Tone;

/**
 * Statut d'une dépense (G-04) : enregistrée, ou annulée avec motif (jamais supprimée).
 */
enum ExpenseStatus: string implements PresentsStatus
{
    case Recorded = 'recorded';
    case Cancelled = 'cancelled';

    public function label(): string
    {
        return match ($this) {
            self::Recorded => 'Enregistrée',
            self::Cancelled => 'Annulée',
        };
    }

    /**
     * Glyphe affiché avec le libellé (docs/ui/02-composants.md §2).
     */
    public function glyph(): string
    {
        return match ($this) {
            self::Recorded => '●',
            self::Cancelled => '×',
        };
    }

    public function tone(): Tone
    {
        return match ($this) {
            self::Recorded => Tone::Success,
            self::Cancelled => Tone::Neutral,
        };
    }
}
