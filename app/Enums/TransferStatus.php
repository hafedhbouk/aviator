<?php

declare(strict_types=1);

namespace App\Enums;

use App\Support\Ui\PresentsStatus;
use App\Support\Ui\Tone;

/**
 * État d'un transfert entre agences (avenant « Évolutions du parc », lot E7).
 */
enum TransferStatus: string implements PresentsStatus
{
    case Requested = 'requested';
    case Approved = 'approved';
    case Refused = 'refused';
    case InTransit = 'in_transit';
    case Received = 'received';
    case Cancelled = 'cancelled';

    public function label(): string
    {
        return match ($this) {
            self::Requested => 'Demandé',
            self::Approved => 'Accordé',
            self::Refused => 'Refusé',
            self::InTransit => 'En transfert',
            self::Received => 'Reçu',
            self::Cancelled => 'Annulé',
        };
    }

    public function glyph(): string
    {
        return match ($this) {
            self::Requested => '◷',
            self::Approved => '◆',
            self::Refused => '✕',
            self::InTransit => '▶',
            self::Received => '✓',
            self::Cancelled => '●',
        };
    }

    public function tone(): Tone
    {
        return match ($this) {
            self::Requested => Tone::Approval,
            self::Approved => Tone::Info,
            self::Refused => Tone::Danger,
            self::InTransit => Tone::Warning,
            self::Received => Tone::Success,
            self::Cancelled => Tone::Neutral,
        };
    }

    /** Transfert encore ouvert : il occupe ou occupera le véhicule. */
    public function isOpen(): bool
    {
        return in_array($this, [self::Requested, self::Approved, self::InTransit], true);
    }
}
