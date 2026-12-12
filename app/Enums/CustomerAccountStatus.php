<?php

declare(strict_types=1);

namespace App\Enums;

use App\Support\Ui\PresentsStatus;
use App\Support\Ui\Tone;

/**
 * Statut d'un compte de l'espace client (D109) : ouvert ou fermé. Un compte fermé ne se
 * connecte plus ; la suppression des données passe par le super admin (D119).
 */
enum CustomerAccountStatus: string implements PresentsStatus
{
    case Active = 'active';
    case Closed = 'closed';

    public function label(): string
    {
        return match ($this) {
            self::Active => 'Ouvert',
            self::Closed => 'Fermé',
        };
    }

    public function glyph(): string
    {
        return match ($this) {
            self::Active => '●',
            self::Closed => '○',
        };
    }

    public function tone(): Tone
    {
        return match ($this) {
            self::Active => Tone::Success,
            self::Closed => Tone::Neutral,
        };
    }
}
