<?php

declare(strict_types=1);

namespace App\Support\Client;

use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Contracts\Encryption\Encrypter;
use Illuminate\Http\Request;

/**
 * Protection des formulaires publics contre les robots sans service étranger (D111) :
 *
 * - champ piège : invisible pour une personne, rempli par la plupart des robots ;
 * - durée minimale de saisie : l'heure d'affichage du formulaire, chiffrée par
 *   l'application, doit dater d'au moins `aviator.client.min_fill_seconds` et d'au plus
 *   `aviator.client.max_form_age_minutes`.
 *
 * Complétée par la limitation des tentatives (App\Support\Client\ClientRateLimits).
 */
final class HumanCheck
{
    /** Nom du champ piège : banal, pour qu'un robot le remplisse. */
    public const HONEYPOT = 'website';

    public const TIMESTAMP = '_form_started';

    public function __construct(private readonly Encrypter $encrypter) {}

    public function token(): string
    {
        return $this->encrypter->encryptString((string) now()->getTimestamp());
    }

    public function passes(Request $request): bool
    {
        if (filled($request->input(self::HONEYPOT))) {
            return false;
        }

        $token = $request->input(self::TIMESTAMP);

        if (! is_string($token) || $token === '') {
            return false;
        }

        try {
            $startedAt = $this->encrypter->decryptString($token);
        } catch (DecryptException) {
            return false;
        }

        if (! ctype_digit($startedAt)) {
            return false;
        }

        $elapsed = now()->getTimestamp() - (int) $startedAt;

        return $elapsed >= (int) config('aviator.client.min_fill_seconds')
            && $elapsed <= (int) config('aviator.client.max_form_age_minutes') * 60;
    }
}
