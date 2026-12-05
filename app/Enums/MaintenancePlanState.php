<?php

declare(strict_types=1);

namespace App\Enums;

use App\Support\Ui\PresentsStatus;
use App\Support\Ui\Tone;

/**
 * État d'un plan d'entretien préventif (G-01, D77), dérivé de son échéance : planifié,
 * en retard dès l'échéance (km ou date) dépassée, ou désactivé.
 */
enum MaintenancePlanState: string implements PresentsStatus
{
    case Scheduled = 'scheduled';
    case Overdue = 'overdue';
    case Inactive = 'inactive';

    public function label(): string
    {
        return match ($this) {
            self::Scheduled => 'Planifié',
            self::Overdue => 'En retard',
            self::Inactive => 'Désactivé',
        };
    }

    /**
     * Glyphe affiché avec le libellé (docs/ui/02-composants.md §2).
     */
    public function glyph(): string
    {
        return match ($this) {
            self::Scheduled => '◆',
            self::Overdue => '▲',
            self::Inactive => '×',
        };
    }

    public function tone(): Tone
    {
        return match ($this) {
            self::Scheduled => Tone::Info,
            self::Overdue => Tone::Danger,
            self::Inactive => Tone::Neutral,
        };
    }
}
