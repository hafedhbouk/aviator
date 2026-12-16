<?php

declare(strict_types=1);

namespace App\Http\Controllers\Client;

use App\Domain\CustomerPortal\Booking\OnlineBooking;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

/**
 * C-Resultats (L-07) : catégories disponibles pour l'agence et la période demandées,
 * calculées par OnlineBooking (mêmes services qu'au comptoir, RG-18). Recherche invalide :
 * retour à l'accueil, erreurs sous les champs.
 */
class SearchController
{
    public function __invoke(Request $request, OnlineBooking $booking): View|RedirectResponse
    {
        try {
            $criteria = $booking->criteria($request->query());
        } catch (ValidationException $exception) {
            return self::backToSearch($request, $exception);
        }

        $results = $booking->available($criteria);

        return view('client.pages.results', [
            'criteria' => $criteria,
            'results' => $results,
            'others' => $results === [] ? $booking->otherAgencies($criteria) : [],
        ]);
    }

    public static function backToSearch(Request $request, ValidationException $exception): RedirectResponse
    {
        $agency = $request->query('agence');

        return redirect()->route('client.home', is_string($agency) ? ['agence' => $agency] : [])
            ->withErrors($exception->errors())
            ->withInput($request->only(['agence', 'depart', 'retour']));
    }
}
