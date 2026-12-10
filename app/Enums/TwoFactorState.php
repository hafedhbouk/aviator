<?php

declare(strict_types=1);

namespace App\Enums;

use App\Models\User;
use App\Support\Ui\PresentsStatus;
use App\Support\Ui\Tone;

/**
 * Double authentification d'un compte (J-03, colonne « 2FA » de BO-Users) : activée ;
 * facultative (utilisateur d'agence, réglage Q76 inactif) ; à activer (obligatoire pour le
 * profil, pas encore configurée : la connexion l'imposera).
 */
enum TwoFactorState: string implements PresentsStatus
{
    case Enabled = 'enabled';
    case Optional = 'optional';
    case Required = 'required';

    public static function of(User $user, bool $requiredForAgencyUsers): self
    {
        if (filled($user->app_authentication_secret)) {
            return self::Enabled;
        }

        return ($user->profile()?->requiresTwoFactor($requiredForAgencyUsers) ?? false) ? self::Required : self::Optional;
    }

    public function label(): string
    {
        return match ($this) {
            self::Enabled => 'activée',
            self::Optional => 'facultative',
            self::Required => 'à activer',
        };
    }

    public function glyph(): string
    {
        return match ($this) {
            self::Enabled => '●',
            self::Optional => '○',
            self::Required => '▲',
        };
    }

    public function tone(): Tone
    {
        return match ($this) {
            self::Enabled => Tone::Success,
            self::Optional => Tone::Neutral,
            self::Required => Tone::Warning,
        };
    }
}
