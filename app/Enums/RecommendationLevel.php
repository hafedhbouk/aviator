<?php

declare(strict_types=1);

namespace App\Enums;

use App\Support\Ui\PresentsStatus;
use App\Support\Ui\Tone;

/**
 * Niveau de recommandation d'un client (K-08 à K-11).
 */
enum RecommendationLevel: string implements PresentsStatus
{
    case Recommended = 'recommended';
    case Standard = 'standard';
    case Watch = 'watch';
    case Blacklist = 'blacklist';

    public function label(): string
    {
        return match ($this) {
            self::Recommended => 'Recommandé',
            self::Standard => 'Standard',
            self::Watch => 'Vigilance',
            self::Blacklist => 'Liste noire',
        };
    }

    /**
     * Glyphe affiché avec le libellé (docs/ui/02-composants.md §2).
     */
    public function glyph(): string
    {
        return match ($this) {
            self::Recommended => '★',
            self::Standard => '○',
            self::Watch => '▲',
            self::Blacklist => '■',
        };
    }

    public function tone(): Tone
    {
        return match ($this) {
            self::Recommended => Tone::Success,
            self::Standard => Tone::Neutral,
            self::Watch => Tone::Warning,
            self::Blacklist => Tone::Dark,
        };
    }
}
