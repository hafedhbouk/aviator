<?php

declare(strict_types=1);

namespace App\Http\Middleware\Client;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Paramètres reçus par l'espace client (revue L19) : un tableau envoyé à la place d'un texte
 * (« ?fil[]=x ») est retiré, comme un champ absent ; il provoquait une erreur 500. Seuls les
 * champs ci-dessous sont des tableaux, et les filtres de « Nos véhicules » (lot R3) sur cette
 * seule page : CatalogueFilter n'en garde que les textes.
 */
class ScalarInput
{
    /** Options d'un devis ou d'une réservation ; clés d'un abonnement push. */
    private const ARRAYS = ['options', 'keys'];

    /** Tableaux admis sur une seule route : cases à cocher des filtres de « Nos véhicules ». */
    private const ROUTE_ARRAYS = ['client.vehicles' => ['type', 'boite', 'places', 'carburant']];

    public function handle(Request $request, Closure $next): Response
    {
        $allowed = [...self::ARRAYS, ...(self::ROUTE_ARRAYS[(string) $request->route()?->getName()] ?? [])];

        foreach ([$request->query, $request->request, ...($request->isJson() ? [$request->json()] : [])] as $bag) {
            foreach ($bag->all() as $name => $value) {
                if (is_array($value) && ! in_array($name, $allowed, true)) {
                    $bag->remove((string) $name);
                }
            }
        }

        return $next($request);
    }
}
