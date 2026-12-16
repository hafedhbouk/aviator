<?php

declare(strict_types=1);

namespace App\Enums;

use App\Support\Ui\PresentsStatus;
use App\Support\Ui\Tone;

/**
 * État d'une page du site public (D127) : jamais publiée ou retirée, publiée, publiée avec
 * un brouillon plus récent que la version en ligne.
 */
enum SitePageStatus: string implements PresentsStatus
{
    case Draft = 'draft';
    case Published = 'published';
    case Changed = 'changed';

    public function label(): string
    {
        return match ($this) {
            self::Draft => 'Non publiée',
            self::Published => 'Publiée',
            self::Changed => 'Publiée, modifications à publier',
        };
    }

    public function glyph(): string
    {
        return match ($this) {
            self::Draft => '○',
            self::Published => '●',
            self::Changed => '◐',
        };
    }

    public function tone(): Tone
    {
        return match ($this) {
            self::Draft => Tone::Neutral,
            self::Published => Tone::Success,
            self::Changed => Tone::Warning,
        };
    }
}
