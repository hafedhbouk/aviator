<?php

declare(strict_types=1);

namespace App\Http\Controllers\Client;

use App\Domain\CustomerPortal\Booking\SearchCriteria;
use App\Domain\CustomerPortal\Catalogue\PublicCatalogue;
use App\Domain\CustomerPortal\Pages\PublicPages;
use App\Http\Client\ClientNavigation;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\View\View;
use Illuminate\Http\Request;

/**
 * C-Accueil (L-06, L-07, L-23) : bandeau, choix de l'agence de départ, catégories de cette
 * agence avec leur prix « à partir de » (PublicCatalogue). Agence inconnue ou absente :
 * la première agence active. Dates proposées : celles de l'adresse ou de la recherche
 * refusée, sinon demain 10:00 pour 3 jours (valeur d'affichage, sans règle métier).
 * Site public ouvert seul (D126) : ni recherche ni réservation, le téléphone de l'agence.
 */
class HomeController
{
    public function __invoke(Request $request, PublicCatalogue $catalogue): View
    {
        $code = $request->query('agence');
        $agency = $catalogue->agency(is_string($code) ? $code : null);

        return view('client.pages.home', [
            'agencies' => $catalogue->agencies(),
            'agency' => $agency,
            'categories' => $agency === null ? [] : $catalogue->categoriesAt($agency, CarbonImmutable::today()),
            'cities' => ClientNavigation::agencyCities(),
            'bookable' => ClientNavigation::areaIsOpen(),
            'phoneHref' => PublicPages::phoneHref($agency?->phone),
            'dates' => self::dates($request),
        ]);
    }

    /**
     * @return array{depart: string, retour: string}
     */
    private static function dates(Request $request): array
    {
        $start = CarbonImmutable::tomorrow()->setTime(10, 0);
        $defaults = [
            'depart' => $start->format(SearchCriteria::DATE_FORMAT),
            'retour' => $start->addDays(3)->format(SearchCriteria::DATE_FORMAT),
        ];

        foreach ($defaults as $field => $default) {
            $value = $request->old($field, $request->query($field));
            $defaults[$field] = is_string($value) && preg_match('/^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}$/', $value) === 1 ? $value : $default;
        }

        return $defaults;
    }
}
