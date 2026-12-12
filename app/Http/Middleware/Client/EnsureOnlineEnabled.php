<?php

declare(strict_types=1);

namespace App\Http\Middleware\Client;

use App\Settings\OnlineSettings;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Espace client fermé (online.enabled = false, valeur par défaut) : toutes ses pages
 * répondent 404, sans révéler qu'elles existent.
 */
class EnsureOnlineEnabled
{
    public function __construct(private readonly OnlineSettings $settings) {}

    public function handle(Request $request, Closure $next): Response
    {
        abort_unless($this->settings->enabled, 404);

        return $next($request);
    }
}
