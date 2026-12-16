<?php

declare(strict_types=1);

namespace App\Http\Middleware\Client;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Cookie de session propre à l'espace client (D109) : une session du back-office n'est
 * jamais lue sur une route client, ni l'inverse. Placé avant le chiffrement des cookies et
 * le démarrage de la session (bootstrap/app.php, liste de priorité).
 */
class UseClientSession
{
    public function handle(Request $request, Closure $next): Response
    {
        config(['session.cookie' => (string) config('aviator.client.session_cookie')]);

        return $next($request);
    }
}
