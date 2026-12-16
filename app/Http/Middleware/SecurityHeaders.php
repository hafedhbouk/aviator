<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Vite;
use Symfony\Component\HttpFoundation\Response;

/**
 * En-têtes de sécurité de toutes les réponses (§6.2 du cahier, revue de sécurité D93).
 *
 * Politique de sécurité du contenu : tout vient de l'application elle-même (polices
 * comprises) ; ni objet, ni cadre, ni balise <base> étrangère. Limite connue, écrite dans
 * docs/securite/revue_phase_9.md : les scripts gardent 'unsafe-inline' et 'unsafe-eval',
 * exigés par Livewire et Alpine dans Filament ; la protection contre l'injection de
 * scripts repose donc sur l'échappement des vues (test d'architecture des sorties brutes).
 * L'espace client n'utilise ni l'un ni l'autre : aucun script en ligne n'y est autorisé (L19).
 */
class SecurityHeaders
{
    /** Écran des états des lieux : seul à pouvoir demander l'appareil photo (photos des dommages). */
    public const CAMERA_ROUTES = ['filament.admin.resources.comptoir.contrats.inspect'];

    public function handle(Request $request, Closure $next): Response
    {
        /** @var Response $response */
        $response = $next($request);

        $headers = $response->headers;
        // Un fichier servi (PrivateFiles, PublicFileController) garde sa propre politique, plus
        // stricte (« sandbox », aucun script) : elle n'est jamais remplacée.
        if (! $headers->has('Content-Security-Policy')) {
            $headers->set('Content-Security-Policy', $this->contentSecurityPolicy($request->routeIs('client.*')));
        }
        $headers->set('X-Content-Type-Options', 'nosniff');
        $headers->set('X-Frame-Options', 'DENY');
        $headers->set('Referrer-Policy', 'strict-origin-when-cross-origin');
        $camera = $request->routeIs(self::CAMERA_ROUTES) ? 'camera=(self)' : 'camera=()';
        $headers->set('Permissions-Policy', $camera.', microphone=(), geolocation=(), payment=(), usb=()');
        $headers->remove('X-Powered-By');

        if (! app()->environment(['local', 'testing']) || $request->isSecure()) {
            $headers->set('Strict-Transport-Security', 'max-age=31536000; includeSubDomains');
        }

        return $response;
    }

    private function contentSecurityPolicy(bool $client): string
    {
        // Serveur de développement de Vite (npm run dev, poste seulement) : jamais en production,
        // où les ressources sont compilées avant le déploiement.
        $hot = '';

        if (Vite::isRunningHot()) {
            $origin = rtrim((string) file_get_contents(Vite::hotFile()));
            $hot = ' '.$origin.' '.preg_replace('/^http/', 'ws', $origin);
        }

        return implode('; ', [
            "default-src 'self'",
            "script-src 'self'".($client ? '' : " 'unsafe-inline' 'unsafe-eval'").$hot,
            "style-src 'self' 'unsafe-inline'".$hot,
            "img-src 'self' data: blob:",
            "font-src 'self' data:",
            "connect-src 'self'".$hot,
            "worker-src 'self'",
            "manifest-src 'self'",
            "frame-src 'none'",
            "object-src 'none'",
            "base-uri 'self'",
            "form-action 'self'",
            "frame-ancestors 'none'",
        ]);
    }
}
