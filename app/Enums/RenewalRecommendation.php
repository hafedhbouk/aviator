<?php

declare(strict_types=1);

namespace App\Enums;

use App\Support\Ui\PresentsStatus;
use App\Support\Ui\Tone;

/**
 * Recommandation de la liste « Renouvellement du parc » (avenant « Évolutions du parc », lot
 * E8, D145, Q142) : affichée seulement, la décision reste celle de la direction. Calculée par
 * App\Domain\Fleet\Renewal\FleetRenewal.
 */
enum RenewalRecommendation: string implements PresentsStatus
{
    case Dispose = 'dispose';
    case Review = 'review';
    case OptionDecision = 'option_decision';
    case Keep = 'keep';

    public function label(): string
    {
        return match ($this) {
            self::Dispose => 'Céder',
            self::Review => 'À examiner',
            self::OptionDecision => 'Option à décider',
            self::Keep => 'Garder',
        };
    }

    public function glyph(): string
    {
        return match ($this) {
            self::Dispose => '!',
            self::Review => '▲',
            self::OptionDecision => '◷',
            self::Keep => '●',
        };
    }

    public function tone(): Tone
    {
        return match ($this) {
            self::Dispose => Tone::Danger,
            self::Review => Tone::Warning,
            self::OptionDecision => Tone::Info,
            self::Keep => Tone::Success,
        };
    }

    /** Ordre de la liste : les plus urgents en tête (vidéo du scénario 6). */
    public function rank(): int
    {
        return match ($this) {
            self::Dispose => 0,
            self::Review => 1,
            self::OptionDecision => 2,
            self::Keep => 3,
        };
    }
}
