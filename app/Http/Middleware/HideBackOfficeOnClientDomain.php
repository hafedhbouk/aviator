<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Le back-office n'existe pas sur le domaine de l'espace client (D109, revue L19) : même
 * application, mais ses routes sans domaine y répondaient aussi (page de connexion comprise).
 * Sans domaine client (poste de développement), rien ne change.
 */
class HideBackOfficeOnClientDomain
{
    public function handle(Request $request, Closure $next): Response
    {
        $domain = config('aviator.client.domain');

        abort_if(is_string($domain) && $domain !== ''
            && strcasecmp($request->getHost(), $domain) === 0
            && $request->is('admin', 'admin/*', 'livewire*'), 404);

        return $next($request);
    }
}
