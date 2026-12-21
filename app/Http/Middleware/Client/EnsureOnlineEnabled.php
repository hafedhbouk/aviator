<?php

declare(strict_types=1);

namespace App\Http\Middleware\Client;

use App\Settings\OnlineSettings;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Ouverture de l'espace client et du site public (D109, D126), deux réglages séparés, fermés
 * par défaut. Une page fermée répond 404, sans révéler qu'elle existe.
 *
 * - online.enabled : toutes les pages de l'espace client.
 * - online.site_enabled seul : les pages de SITE_ROUTES seulement ; ni compte, ni recherche,
 *   ni devis, ni réservation. Une route absente de cette liste reste donc fermée.
 */
class EnsureOnlineEnabled
{
    /** Pages servies par le site public quand l'espace client est fermé. */
    public const SITE_ROUTES = [
        'client.home', 'client.vehicles', 'client.prices', 'client.category', 'client.agency', 'client.agencies', 'client.terms', 'client.privacy', 'client.contact', 'client.contact.store',
        'client.services', 'client.about', 'client.faq', 'client.legal-notice', 'client.sitemap',
    ];

    public function __construct(private readonly OnlineSettings $settings) {}

    public function handle(Request $request, Closure $next): Response
    {
        $open = $this->settings->enabled
            || ($this->settings->site_enabled && $request->routeIs(self::SITE_ROUTES));

        abort_unless($open, 404);

        return $next($request);
    }
}
