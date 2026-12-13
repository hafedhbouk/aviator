<?php

declare(strict_types=1);

namespace App\Http\Controllers\Client;

use App\Domain\CustomerPortal\Booking\BookingResult;
use App\Domain\CustomerPortal\Booking\Exceptions\CategoryUnavailable;
use App\Domain\CustomerPortal\Booking\OnlineBooking;
use App\Domain\CustomerPortal\Booking\PlaceOnlineReservation;
use App\Domain\CustomerPortal\CustomerPortal;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

/**
 * Réservation en ligne depuis le devis (L-09, D114, D115) : POST puis redirection vers
 * l'écran de fin (`client.booking-result`), qui lit le résultat en session une seule fois.
 * Toutes les règles sont dans PlaceOnlineReservation.
 */
class BookingController
{
    public const SESSION_KEY = 'client.booking_result';

    public function store(Request $request, OnlineBooking $booking, PlaceOnlineReservation $place, CustomerPortal $portal): RedirectResponse
    {
        $input = $request->only(['agence', 'depart', 'retour']);

        try {
            $criteria = $booking->criteria($input);
        } catch (ValidationException $exception) {
            return redirect()->route('client.home', is_string($input['agence'] ?? null) ? ['agence' => $input['agence']] : [])
                ->withErrors($exception->errors())->withInput($input);
        }

        $category = $request->input('categorie');
        $options = $request->input('options', []);
        $codes = is_array($options) ? array_values(array_filter($options, 'is_string')) : [];
        $account = $portal->account();
        abort_if($account === null, 403);

        try {
            $result = $place->handle($account, $criteria, is_string($category) ? $category : '', $codes);
        } catch (CategoryUnavailable $exception) {
            return redirect()->route('client.results', $criteria->query())->with('status', $exception->getMessage());
        }

        return redirect()->route('client.booking-result')->with(self::SESSION_KEY, $result->toArray());
    }

    public function show(Request $request): View|RedirectResponse
    {
        $stored = $request->session()->get(self::SESSION_KEY);
        $result = is_array($stored) ? BookingResult::fromArray($stored) : null;

        if ($result === null) {
            return redirect()->route('client.home');
        }

        return view('client.pages.booking-result', ['result' => $result]);
    }
}
