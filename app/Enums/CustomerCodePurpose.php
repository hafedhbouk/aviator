<?php

declare(strict_types=1);

namespace App\Enums;

/**
 * Usage d'un code à 6 chiffres de l'espace client (L-01).
 */
enum CustomerCodePurpose: string
{
    case EmailVerification = 'email_verification';
    case PasswordReset = 'password_reset';

    /** Objet du courriel qui porte le code. */
    public function subject(): string
    {
        return match ($this) {
            self::EmailVerification => 'Votre code de vérification Aviator',
            self::PasswordReset => 'Réinitialisation de votre mot de passe Aviator',
        };
    }
}
