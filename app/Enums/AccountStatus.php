<?php

declare(strict_types=1);

namespace App\Enums;

use App\Support\Ui\PresentsStatus;
use App\Support\Ui\Tone;

/**
 * Statut d'un compte du back-office (BO-Users) : actif ou désactivé, jamais supprimé (J-01).
 */
enum AccountStatus: string implements PresentsStatus
{
    case Active = 'active';
    case Disabled = 'disabled';

    public static function of(bool $isActive): self
    {
        return $isActive ? self::Active : self::Disabled;
    }

    public function label(): string
    {
        return match ($this) {
            self::Active => 'Actif',
            self::Disabled => 'Désactivé',
        };
    }

    public function glyph(): string
    {
        return match ($this) {
            self::Active => '●',
            self::Disabled => '○',
        };
    }

    public function tone(): Tone
    {
        return match ($this) {
            self::Active => Tone::Success,
            self::Disabled => Tone::Neutral,
        };
    }
}
