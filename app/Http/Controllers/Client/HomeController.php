<?php

declare(strict_types=1);

namespace App\Http\Controllers\Client;

use App\Domain\CustomerPortal\Catalogue\PublicCatalogue;
use App\Http\Client\ClientNavigation;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\View\View;
use Illuminate\Http\Request;

/**
 * C-Accueil (L-06, L-07, L-23) : bandeau, choix de l'agence de départ, catégories de cette
 * agence avec leur prix « à partir de » (PublicCatalogue). Agence inconnue ou absente :
 * la première agence active. La recherche par dates arrive au lot L7.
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
        ]);
    }
}
