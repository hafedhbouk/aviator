<?php

declare(strict_types=1);

namespace App\Enums;

use App\Support\Ui\PresentsStatus;
use App\Support\Ui\Tone;

/**
 * Aide à la décision de fin de leasing (avenant « Évolutions du parc », lot E8, D145, Q142) :
 * recommandation affichée seulement ; l'issue s'enregistre sur le financement, par la
 * direction. Calculée par App\Domain\Fleet\Renewal\RenewalDecision.
 */
enum LeaseEndRecommendation: string implements PresentsStatus
{
    case Exercise = 'exercise';
    case Review = 'review';
    case Return = 'return';

    public function label(): string
    {
        return match ($this) {
            self::Exercise => 'Lever l\'option',
            self::Review => 'À examiner',
            self::Return => 'Restituer',
        };
    }

    public function glyph(): string
    {
        return match ($this) {
            self::Exercise => '✓',
            self::Review => '▲',
            self::Return => '↩',
        };
    }

    public function tone(): Tone
    {
        return match ($this) {
            self::Exercise => Tone::Success,
            self::Review => Tone::Warning,
            self::Return => Tone::Info,
        };
    }
}
