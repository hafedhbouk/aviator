<?php

declare(strict_types=1);

namespace App\Domain\CustomerPortal\Accounts;

/**
 * Numéro de téléphone saisi dans l'espace client, ramené à une forme unique (« +216 » suivi
 * de 8 chiffres pour un numéro tunisien), pour l'inscription et la connexion par téléphone.
 */
final class PhoneNumber
{
    /** Forme normalisée, ou null si la saisie n'est pas un numéro. */
    public static function normalize(string $input): ?string
    {
        $digits = (string) preg_replace('/[\s.\-()]/', '', trim($input));

        if (str_starts_with($digits, '00')) {
            $digits = '+'.substr($digits, 2);
        }

        if (preg_match('/^[2-9]\d{7}$/', $digits) === 1) {
            return '+216'.$digits;
        }

        return preg_match('/^\+[1-9]\d{7,14}$/', $digits) === 1 ? $digits : null;
    }
}
