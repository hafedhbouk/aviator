<?php

declare(strict_types=1);

namespace App\Http\Controllers\Client;

use App\Domain\CustomerPortal\Accounts\AccountLinks;
use App\Domain\CustomerPortal\CustomerPortal;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/**
 * C-Connexion, étape 3 « Déjà client d'une agence ? » (L-02, D112), facultative : après la
 * création du compte, et depuis « Mon compte ». Même réponse qu'une fiche corresponde ou
 * non ; toutes les règles sont dans AccountLinks.
 */
class LinkController
{
    public function show(CustomerPortal $portal): View
    {
        $account = $portal->account();
        abort_if($account === null, 404);

        return view('client.pages.link', [
            'account' => $account,
            'canRequest' => AccountLinks::canRequest($account),
        ]);
    }

    public function store(Request $request, CustomerPortal $portal, AccountLinks $links): RedirectResponse
    {
        $account = $portal->account();
        abort_if($account === null, 404);

        $data = $request->validate(
            [AccountLinks::FIELD => ['required', 'string', 'max:64']],
            [],
            [AccountLinks::FIELD => 'numéro de CIN, passeport ou permis'],
        );

        $links->request($account, (string) $data[AccountLinks::FIELD]);

        // L'en-tête « Étape 3 sur 3 » reste affiché après l'envoi, pendant l'inscription.
        return redirect()->route('client.link', $request->query('etape') === '3' ? ['etape' => 3] : []);
    }
}
