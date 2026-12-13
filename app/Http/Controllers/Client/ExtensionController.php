<?php

declare(strict_types=1);

namespace App\Http\Controllers\Client;

use App\Domain\CustomerPortal\CustomerPortal;
use App\Domain\CustomerPortal\Rentals\ExtensionChoice;
use App\Domain\CustomerPortal\Rentals\ExtensionRequests;
use App\Domain\CustomerPortal\Rentals\MyRentals;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

/**
 * « Prolonger ma location » (C-Locations, L-15, D116) : dates proposées avec leur
 * disponibilité, lue par le serveur à l'affichage et à l'envoi. Location d'un autre client,
 * non en cours ou inconnue : 404. Toutes les règles sont dans ExtensionRequests.
 */
class ExtensionController
{
    public function show(string $rental, Request $request, ExtensionRequests $extensions): View
    {
        $form = $extensions->form($rental);
        abort_if($form === null, 404);

        $selected = $request->query('retour');

        return view('client.pages.rental-extension', [
            'form' => $form,
            'selected' => $form->choice(is_string($selected) ? $selected : null) ?? $this->firstAvailable($form->choices),
        ]);
    }

    public function store(string $rental, Request $request, ExtensionRequests $extensions, CustomerPortal $portal): RedirectResponse
    {
        $account = $portal->account();
        abort_if($account === null || $extensions->form($rental) === null, 404);

        $value = $request->input('retour');

        try {
            $extensions->request($account, $rental, is_string($value) ? $value : null);
        } catch (ValidationException $exception) {
            return redirect()->route('client.rentals.extension', ['rental' => $rental])->withErrors($exception->errors());
        }

        return redirect()->route('client.rentals', ['onglet' => MyRentals::TAB_CURRENT])
            ->with('status', 'Demande de prolongation envoyée : l\'agence vous répond par notification.');
    }

    /**
     * @param  list<ExtensionChoice>  $choices
     */
    private function firstAvailable(array $choices): ?ExtensionChoice
    {
        foreach ($choices as $choice) {
            if ($choice->available) {
                return $choice;
            }
        }

        return $choices[0] ?? null;
    }
}
