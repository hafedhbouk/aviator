<?php

declare(strict_types=1);

namespace App\Enums;

use App\Support\Ui\PresentsStatus;
use App\Support\Ui\Tone;

/**
 * État de santé d'un véhicule ou d'un de ses points (avenant « Évolutions du parc », lot E3) :
 * le plus grave des points l'emporte. Calculé par App\Domain\Fleet\Health\VehicleHealth.
 */
enum VehicleHealthLevel: string implements PresentsStatus
{
    case Good = 'good';
    case Watch = 'watch';
    case Action = 'action';

    public function label(): string
    {
        return match ($this) {
            self::Good => 'Bon état',
            self::Watch => 'À surveiller',
            self::Action => 'Action requise',
        };
    }

    public function glyph(): string
    {
        return match ($this) {
            self::Good => '●',
            self::Watch => '▲',
            self::Action => '!',
        };
    }

    public function tone(): Tone
    {
        return match ($this) {
            self::Good => Tone::Success,
            self::Watch => Tone::Warning,
            self::Action => Tone::Danger,
        };
    }

    /** Rang de gravité, pour trier et retenir le plus grave. */
    public function rank(): int
    {
        return match ($this) {
            self::Good => 0,
            self::Watch => 1,
            self::Action => 2,
        };
    }

    public static function worst(self ...$levels): self
    {
        $worst = self::Good;
        foreach ($levels as $level) {
            if ($level->rank() > $worst->rank()) {
                $worst = $level;
            }
        }

        return $worst;
    }
}
