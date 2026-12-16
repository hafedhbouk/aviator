<?php

declare(strict_types=1);

namespace App\Support\Client;

use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;

/**
 * Limitation des tentatives de l'espace client (§6.2 du cahier, D111), par adresse IP ; par
 * identifiant saisi, le verrouillage de App\Domain\CustomerPortal\Accounts\CustomerAccounts.
 * Seuils dans config/aviator.php (section client.rate_limits).
 */
final class ClientRateLimits
{
    public const PAGES = 'client-pages';

    public const LOGIN = 'client-login';

    public const REGISTER = 'client-register';

    public const FORMS = 'client-forms';

    public const CONTACT = 'client-contact';

    public static function register(): void
    {
        RateLimiter::for(self::PAGES, fn (Request $request): Limit => Limit::perMinute(self::limit('pages'))
            ->by('ip:'.$request->ip()));

        // Par identifiant : verrouillage de CustomerAccounts (5 échecs, 15 minutes), avec son message.
        RateLimiter::for(self::LOGIN, fn (Request $request): Limit => Limit::perMinute(self::limit('login_per_ip'))
            ->by('ip:'.$request->ip()));

        RateLimiter::for(self::REGISTER, fn (Request $request): Limit => Limit::perHour(self::limit('register_per_hour'))
            ->by('ip:'.$request->ip()));

        RateLimiter::for(self::CONTACT, fn (Request $request): Limit => Limit::perHour(self::limit('contact_per_hour'))
            ->by('ip:'.$request->ip()));

        RateLimiter::for(self::FORMS, fn (Request $request): Limit => Limit::perMinute(self::limit('forms'))
            ->by('ip:'.$request->ip()));
    }

    private static function limit(string $key): int
    {
        return (int) config('aviator.client.rate_limits.'.$key);
    }
}
