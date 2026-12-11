<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Support\Ui\DesignTokens;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Response;

/**
 * Application installable (J-11, D85) : manifeste, service worker et page « Hors
 * connexion ». Routes publiques (le navigateur les charge sans session) qui ne
 * contiennent aucune donnée : rien de l'application n'est mis en cache sur l'appareil.
 */
final class PwaController
{
    /** Portée de l'application installée : le back-office. */
    public const SCOPE = '/admin';

    public function manifest(): JsonResponse
    {
        $theme = DesignTokens::color('marine-900');

        return response()->json([
            'id' => self::SCOPE,
            'name' => 'Aviator · gestion',
            'short_name' => 'Aviator',
            'description' => 'Application de gestion d\'Aviator, location de voitures.',
            'lang' => 'fr',
            'dir' => 'ltr',
            'start_url' => self::SCOPE,
            'scope' => self::SCOPE,
            'display' => 'standalone',
            'orientation' => 'any',
            'background_color' => $theme,
            'theme_color' => $theme,
            'icons' => [
                ['src' => asset('images/pwa/icon-192.png'), 'sizes' => '192x192', 'type' => 'image/png', 'purpose' => 'any'],
                ['src' => asset('images/pwa/icon-512.png'), 'sizes' => '512x512', 'type' => 'image/png', 'purpose' => 'any'],
                ['src' => asset('images/pwa/icon-maskable-512.png'), 'sizes' => '512x512', 'type' => 'image/png', 'purpose' => 'maskable'],
            ],
        ], 200, ['Content-Type' => 'application/manifest+json'], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
    }

    public function serviceWorker(): Response
    {
        return response()
            ->view('pwa.service-worker', [
                'version' => self::version(),
                'offlineUrl' => route('pwa.offline', absolute: false),
                'precache' => [
                    route('pwa.offline', absolute: false),
                    '/images/pwa/icon-192.png',
                ],
                'scope' => self::SCOPE,
            ])
            ->header('Content-Type', 'text/javascript; charset=utf-8')
            // Toujours relu : une nouvelle version de l'application remplace l'ancien worker.
            ->header('Cache-Control', 'no-cache, no-store, must-revalidate')
            // Le worker est servi sous /admin/ mais contrôle /admin (sans barre finale).
            ->header('Service-Worker-Allowed', self::SCOPE);
    }

    public function offline(): Response
    {
        // Les tokens sont écrits pour Tailwind (@theme) : en CSS simple, ce sont des variables de :root.
        $tokens = (string) file_get_contents(resource_path(DesignTokens::PATH));
        $tokens = (string) preg_replace(['/@theme\s*\{/', '/^@utility.*$/m'], [':root {', ''], $tokens);

        return response()->view('pwa.offline', ['tokens' => $tokens]);
    }

    /**
     * Version du cache : empreinte du manifeste Vite de la version installée (une
     * archive = des ressources nouvelles), sinon « dev ».
     */
    public static function version(): string
    {
        $manifest = public_path('build/manifest.json');

        return is_file($manifest) ? substr((string) hash_file('sha256', $manifest), 0, 12) : 'dev';
    }
}
