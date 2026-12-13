<?php

declare(strict_types=1);

namespace App\Http\Controllers\Client;

use App\Domain\CustomerPortal\CustomerPortal;
use App\Domain\CustomerPortal\Profile\MyProfile;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/**
 * C-Compte, « Coordonnées » et « Offres et messages commerciaux » (L-03, K-07). Sans fiche
 * rattachée : 404 pour les coordonnées, aucun consentement enregistré. Règles : MyProfile.
 */
class ProfileController
{
    public function edit(CustomerPortal $portal, MyProfile $profile): View
    {
        $account = $portal->account();
        $form = $account === null ? null : $profile->contactForm($account);
        abort_if($form === null, 404);

        return view('client.pages.profile-contact', ['form' => $form, 'email' => $account->email]);
    }

    public function update(Request $request, CustomerPortal $portal, MyProfile $profile): RedirectResponse
    {
        $account = $portal->account();
        abort_if($account === null || $profile->contactForm($account) === null, 404);

        $profile->updateContact($account, $request->only(['phone', 'address', 'city']));

        return redirect()->route('client.account')->with('status', 'Vos coordonnées sont enregistrées.');
    }

    public function consent(Request $request, CustomerPortal $portal, MyProfile $profile): RedirectResponse
    {
        $account = $portal->account();
        abort_if($account === null, 404);

        $granted = $request->boolean('marketing');

        if (! $profile->setMarketingConsent($account, $granted)) {
            return redirect()->route('client.account');
        }

        return redirect()->route('client.account')->with('status', $granted
            ? 'Vous recevrez les offres et messages commerciaux d\'Aviator par notification. Vous pouvez changer d\'avis à tout moment.'
            : 'Vous ne recevrez plus d\'offres ni de messages commerciaux.');
    }
}
