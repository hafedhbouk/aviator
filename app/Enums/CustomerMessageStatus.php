<?php

declare(strict_types=1);

namespace App\Enums;

use App\Support\Ui\PresentsStatus;
use App\Support\Ui\Tone;

/**
 * Suivi d'une demande de l'espace client (L-18) : envoyée (en attente de l'agence),
 * répondue, résolue (close par l'agence ; le client ne peut plus y répondre).
 */
enum CustomerMessageStatus: string implements PresentsStatus
{
    case Sent = 'sent';
    case Answered = 'answered';
    case Resolved = 'resolved';

    public function label(): string
    {
        return match ($this) {
            self::Sent => 'Envoyée',
            self::Answered => 'Répondue',
            self::Resolved => 'Résolue',
        };
    }

    public function glyph(): string
    {
        return match ($this) {
            self::Sent => '◌',
            self::Answered => '◆',
            self::Resolved => '●',
        };
    }

    public function tone(): Tone
    {
        return match ($this) {
            self::Sent => Tone::Neutral,
            self::Answered => Tone::Info,
            self::Resolved => Tone::Success,
        };
    }
}
