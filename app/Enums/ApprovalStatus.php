<?php

declare(strict_types=1);

namespace App\Enums;

use App\Support\Ui\PresentsStatus;
use App\Support\Ui\Tone;

/**
 * État d'une demande d'approbation. Une demande n'est tranchée qu'une fois ; « annulée »
 * quand son objet change ou disparaît avant la décision (remise modifiée, réservation
 * annulée).
 */
enum ApprovalStatus: string implements PresentsStatus
{
    case Pending = 'pending';
    case Approved = 'approved';
    case Rejected = 'rejected';
    case Cancelled = 'cancelled';

    public function label(): string
    {
        return match ($this) {
            self::Pending => 'En attente',
            self::Approved => 'Approuvée',
            self::Rejected => 'Refusée',
            self::Cancelled => 'Annulée',
        };
    }

    public function color(): string
    {
        return match ($this) {
            self::Pending => 'warning',
            self::Approved => 'success',
            self::Rejected => 'danger',
            self::Cancelled => 'gray',
        };
    }

    /**
     * Glyphe affiché avec le libellé (docs/ui/02-composants.md §2).
     * TODO(UI-C4) : glyphe et ton proposés pour Approved, Rejected, Cancelled, absents de la maquette.
     */
    public function glyph(): string
    {
        return match ($this) {
            self::Pending => '◷',
            self::Approved => '●',
            self::Rejected => '×',
            self::Cancelled => '×',
        };
    }

    public function tone(): Tone
    {
        return match ($this) {
            self::Pending => Tone::Approval,
            self::Approved => Tone::Success,
            self::Rejected => Tone::Danger,
            self::Cancelled => Tone::Neutral,
        };
    }
}
