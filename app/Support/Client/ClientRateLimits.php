<?php

declare(strict_types=1);

namespace App\Support\Client;

use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;

/**
 * Limitation des tentatives de l'espace client (§6.2 du cahier, D111), par adresse IP et,
 * pour la connexion, par identifiant saisi. Les seuils sont dans config/aviator.php
 * (section client.rate_limits).
 */
final class ClientRateLimits
{
    public const PAGES = 'client-pages';

    public const LOGIN = 'client-login';

    public const REGISTER = 'client-register';

    public const FORMS = 'client-forms';

    public static function register(): void
    {
        RateLimiter::for(self::PAGES, fn (Request $request): Limit => Limit::perMinute(self::limit('pages'))
            ->by('ip:'.$request->ip()));

        RateLimiter::for(self::LOGIN, function (Request $request): array {
            $identifier = mb_strtolower(trim((string) $request->input('login')));

            return [
                Limit::perMinute(self::limit('login_per_ip'))->by('ip:'.$request->ip()),
                Limit::perMinute(self::limit('login_per_identifier'))->by('id:'.sha1($identifier)),
            ];
        });

        RateLimiter::for(self::REGISTER, fn (Request $request): Limit => Limit::perHour(self::limit('register_per_hour'))
            ->by('ip:'.$request->ip()));

        RateLimiter::for(self::FORMS, fn (Request $request): Limit => Limit::perMinute(self::limit('forms'))
            ->by('ip:'.$request->ip()));
    }

    private static function limit(string $key): int
    {
        return (int) config('aviator.client.rate_limits.'.$key);
    }
}
