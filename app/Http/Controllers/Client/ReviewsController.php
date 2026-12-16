<?php

declare(strict_types=1);

namespace App\Http\Controllers\Client;

use App\Domain\CustomerPortal\CustomerPortal;
use App\Domain\CustomerPortal\Rentals\MyRentals;
use App\Domain\CustomerPortal\Reviews\MyReviews;
use App\Domain\CustomerPortal\Reviews\ReviewRating;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/**
 * Avis après location (L-19, D117), par l'ULID du contrat : page depuis « Mes locations »,
 * carte de C-Messages. Contrat d'un autre client, non clôturé ou déjà noté : 404 (RG-19).
 * Règles : MyReviews.
 */
class ReviewsController
{
    /** Retour après l'envoi : page d'origine (C-Messages ou C-Locations). */
    private const RETURNS = ['messages' => 'client.messages', 'locations' => 'client.rentals'];

    public function show(string $rental, MyReviews $reviews): View
    {
        $card = $reviews->form($rental);
        abort_if($card === null, 404);

        return view('client.pages.review', ['card' => $card]);
    }

    public function store(string $rental, Request $request, CustomerPortal $portal, MyReviews $reviews): RedirectResponse
    {
        $account = $portal->account();
        abort_if($account === null, 404);

        $review = $reviews->submit($account, $rental, $request->only([MyReviews::FIELD_RATING, MyReviews::FIELD_COMMENT]));
        abort_if($review === null, 404);

        $route = self::RETURNS[(string) $request->input('retour')] ?? 'client.rentals';

        return redirect()->route($route, $route === 'client.rentals' ? ['onglet' => MyRentals::TAB_PAST] : [])
            ->with('review_sent', ReviewRating::label($review->rating))
            ->with('status', 'Merci pour votre avis : il aide Aviator à s\'améliorer.');
    }
}
