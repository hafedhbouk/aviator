<?php

declare(strict_types=1);

namespace App\Http\Controllers\Client;

use App\Domain\CustomerPortal\Booking\Exceptions\CategoryUnavailable;
use App\Domain\CustomerPortal\Booking\OnlineBooking;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

/**
 * C-Devis (L-08) : devis d'une catégorie pour la recherche, recalculé par le serveur à
 * chaque option (formulaire GET renvoyé au changement). Le visiteur qui veut réserver
 * passe par la connexion et revient au même devis (« reserve », sous la garde customer).
 */
class QuoteController
{
    public function show(Request $request, OnlineBooking $booking): View|RedirectResponse
    {
        try {
            $criteria = $booking->criteria($request->query());
        } catch (ValidationException $exception) {
            return SearchController::backToSearch($request, $exception);
        }

        $category = $request->query('categorie');
        $options = $request->query('options', []);
        $codes = is_array($options) ? array_values(array_filter($options, 'is_string')) : [];

        try {
            $quote = $booking->quote($criteria, is_string($category) ? $category : '', $codes);
        } catch (CategoryUnavailable $exception) {
            return redirect()->route('client.results', $criteria->query())->with('status', $exception->getMessage());
        }

        return view('client.pages.quote', ['quote' => $quote]);
    }

    /**
     * Retour au devis après la connexion : la garde customer envoie le visiteur à la
     * connexion en gardant cette adresse (url.intended), puis le ramène ici.
     * TODO(L8) : enregistrement de la réservation en ligne (SaveReservation, canal online).
     */
    public function reserve(Request $request): RedirectResponse
    {
        return redirect()->route('client.quote', $request->query());
    }
}
