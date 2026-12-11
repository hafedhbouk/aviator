<?php

declare(strict_types=1);

namespace App\Domain\Notifications;

/**
 * Adresses de services de push acceptées pour un abonnement (D86, revue de sécurité) :
 * HTTPS, port par défaut, hôte de la liste `aviator.push.allowed_hosts`. Le serveur
 * envoie une requête à l'adresse de chaque abonnement : sans ce contrôle, un abonnement
 * falsifié lui ferait appeler n'importe quelle adresse, y compris interne.
 */
final class PushEndpoints
{
    public static function isAllowed(string $endpoint): bool
    {
        $parts = parse_url($endpoint);

        if ($parts === false || ($parts['scheme'] ?? '') !== 'https' || isset($parts['user']) || isset($parts['pass'])) {
            return false;
        }

        if (isset($parts['port']) && $parts['port'] !== 443) {
            return false;
        }

        $host = strtolower($parts['host'] ?? '');

        if ($host === '') {
            return false;
        }

        /** @var list<string> $allowed */
        $allowed = (array) config('aviator.push.allowed_hosts', []);

        foreach ($allowed as $entry) {
            $entry = strtolower($entry);

            if (str_starts_with($entry, '.') ? str_ends_with($host, $entry) && strlen($host) > strlen($entry) : $host === $entry) {
                return true;
            }
        }

        return false;
    }
}
