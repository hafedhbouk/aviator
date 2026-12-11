<?php

declare(strict_types=1);

namespace App\Enums;

use App\Support\Ui\PresentsStatus;
use App\Support\Ui\Tone;

/**
 * État affiché d'un contrôle de la clôture mensuelle (E26, D89) : conforme, à vérifier,
 * vérifié (case cochée), bloquant, sans objet.
 */
enum ClosingCheckState: string implements PresentsStatus
{
    case Ok = 'ok';
    case Review = 'review';
    case Verified = 'verified';
    case Blocking = 'blocking';
    case NotApplicable = 'not_applicable';

    public function label(): string
    {
        return match ($this) {
            self::Ok => 'OK',
            self::Review => 'À vérifier',
            self::Verified => 'Vérifié',
            self::Blocking => 'Bloquant',
            self::NotApplicable => 'Sans objet',
        };
    }

    public function glyph(): string
    {
        return match ($this) {
            self::Ok, self::Verified => '✓',
            self::Review => '◆',
            self::Blocking => '✕',
            self::NotApplicable => '—',
        };
    }

    public function tone(): Tone
    {
        return match ($this) {
            self::Ok, self::Verified => Tone::Success,
            self::Review => Tone::Warning,
            self::Blocking => Tone::Danger,
            self::NotApplicable => Tone::Neutral,
        };
    }
}
