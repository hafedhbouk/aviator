<?php

declare(strict_types=1);

namespace App\Enums;

use App\Support\Ui\PresentsStatus;
use App\Support\Ui\Tone;

/**
 * Pièce envoyée en ligne (D118) : envoyée, puis vérifiée ou refusée par l'agence.
 */
enum CustomerDocumentStatus: string implements PresentsStatus
{
    case Sent = 'sent';
    case Verified = 'verified';
    case Rejected = 'rejected';

    public function label(): string
    {
        return match ($this) {
            self::Sent => 'Envoyée · en vérification',
            self::Verified => 'Vérifiée',
            self::Rejected => 'Refusée',
        };
    }

    public function glyph(): string
    {
        return match ($this) {
            self::Sent => '◷',
            self::Verified => '●',
            self::Rejected => '✕',
        };
    }

    public function tone(): Tone
    {
        return match ($this) {
            self::Sent => Tone::Info,
            self::Verified => Tone::Success,
            self::Rejected => Tone::Danger,
        };
    }
}
