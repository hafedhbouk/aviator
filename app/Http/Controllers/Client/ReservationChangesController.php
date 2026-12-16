<?php

declare(strict_types=1);

namespace App\Http\Controllers\Client;

use App\Domain\CustomerPortal\CustomerPortal;
use App\Domain\CustomerPortal\Rentals\ChangeOutcome;
use App\Domain\CustomerPortal\Rentals\ReservationChanges;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

/**
 * Modifier ou annuler une réservation à venir (C-Locations, L-11, D116), par l'ULID de la
 * réservation. Aperçu du nouveau prix par un formulaire GET recalculé par le serveur ;
 * enregistrement en POST, recalculé de nouveau. Réservation d'un autre client, passée ou
 * inconnue : 404 (RG-19). Règles : ReservationChanges.
 */
class ReservationChangesController
{
    private const FIELDS = [ReservationChanges::FIELD_START, ReservationChanges::FIELD_END, ReservationChanges::FIELD_OPTIONS];

    public function edit(string $reservation, Request $request, ReservationChanges $changes): View|RedirectResponse
    {
        $input = $request->query->has(ReservationChanges::FIELD_START) ? $request->only(self::FIELDS) : null;

        try {
            $form = $changes->form($reservation, $input);
        } catch (ValidationException $exception) {
            return redirect()->route('client.reservations.change', ['reservation' => $reservation])
                ->withErrors($exception->errors())->withInput($request->only(self::FIELDS));
        }

        abort_if($form === null, 404);

        return view('client.pages.reservation-change', ['form' => $form]);
    }

    public function update(string $reservation, Request $request, CustomerPortal $portal, ReservationChanges $changes): RedirectResponse
    {
        $account = $portal->account();
        abort_if($account === null || $changes->form($reservation) === null, 404);

        $outcome = $changes->change($account, $reservation, $request->only(self::FIELDS));

        return redirect()->route('client.rentals')->with('status', $outcome === ChangeOutcome::Applied
            ? 'Réservation modifiée. Le prix a été recalculé ; vous réglez à l\'agence, au départ.'
            : 'Demande de modification envoyée à l\'agence : elle vous répond par notification.');
    }

    public function confirmCancel(string $reservation, ReservationChanges $changes): View
    {
        $form = $changes->form($reservation);
        abort_if($form === null, 404);

        return view('client.pages.reservation-cancel', ['form' => $form, 'direct' => $changes->cancelsDirectly($reservation)]);
    }

    public function cancel(string $reservation, CustomerPortal $portal, ReservationChanges $changes): RedirectResponse
    {
        $account = $portal->account();
        abort_if($account === null || $changes->form($reservation) === null, 404);

        $outcome = $changes->cancel($account, $reservation);

        return redirect()->route('client.rentals')->with('status', $outcome === ChangeOutcome::Applied
            ? 'Réservation annulée.'
            : 'Demande d\'annulation envoyée à l\'agence : elle vous répond par notification.');
    }
}
