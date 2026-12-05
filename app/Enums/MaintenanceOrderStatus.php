<?php

declare(strict_types=1);

namespace App\Enums;

use App\Support\Ui\PresentsStatus;
use App\Support\Ui\Tone;

/**
 * Statut d'un ordre de maintenance (G-02, BO-Maintenance) : planifié, en cours (véhicule
 * « En maintenance », G-03), terminé, annulé (motif obligatoire, D69).
 */
enum MaintenanceOrderStatus: string implements PresentsStatus
{
    case Planned = 'planned';
    case InProgress = 'in_progress';
    case Done = 'done';
    case Cancelled = 'cancelled';

    public function label(): string
    {
        return match ($this) {
            self::Planned => 'Planifié',
            self::InProgress => 'En cours',
            self::Done => 'Terminé',
            self::Cancelled => 'Annulé',
        };
    }

    /**
     * Glyphe affiché avec le libellé (docs/ui/02-composants.md §2).
     */
    public function glyph(): string
    {
        return match ($this) {
            self::Planned => '◆',
            self::InProgress => '▲',
            self::Done => '●',
            self::Cancelled => '×',
        };
    }

    public function tone(): Tone
    {
        return match ($this) {
            self::Planned => Tone::Info,
            self::InProgress => Tone::Warning,
            self::Done => Tone::Success,
            self::Cancelled => Tone::Neutral,
        };
    }
}
