<?php

declare(strict_types=1);

namespace App\Http\Middleware\Client;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Paramètres reçus par l'espace client (revue L19) : un tableau envoyé à la place d'un texte
 * (« ?fil[]=x ») est retiré, comme un champ absent ; il provoquait une erreur 500. Seuls les
 * champs ci-dessous sont des tableaux.
 */
class ScalarInput
{
    /** Options d'un devis ou d'une réservation ; clés d'un abonnement push. */
    private const ARRAYS = ['options', 'keys'];

    public function handle(Request $request, Closure $next): Response
    {
        foreach ([$request->query, $request->request, ...($request->isJson() ? [$request->json()] : [])] as $bag) {
            foreach ($bag->all() as $name => $value) {
                if (is_array($value) && ! in_array($name, self::ARRAYS, true)) {
                    $bag->remove((string) $name);
                }
            }
        }

        return $next($request);
    }
}
