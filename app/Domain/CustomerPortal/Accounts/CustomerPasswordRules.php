<?php

declare(strict_types=1);

namespace App\Domain\CustomerPortal\Accounts;

use App\Rules\PasswordDoesNotContainIdentity;
use Illuminate\Validation\Rules\Password;

/**
 * Règle du mot de passe d'un compte client (maquette C-Connexion : « 10 caractères ou
 * plus ») : longueur réglable (`aviator.client.password_min_length`), sans vérification en
 * ligne (D19), sans le nom ni l'adresse du client.
 */
final class CustomerPasswordRules
{
    /**
     * @return list<mixed>
     */
    public static function for(?string $email, ?string $name): array
    {
        return [
            'required',
            'string',
            Password::min((int) config('aviator.client.password_min_length'))->max(128),
            new PasswordDoesNotContainIdentity($email, $name),
        ];
    }
}
