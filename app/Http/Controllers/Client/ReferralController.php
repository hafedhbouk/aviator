<?php

declare(strict_types=1);

namespace App\Http\Controllers\Client;

use App\Domain\CustomerPortal\Referral\Referrals;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/**
 * Lien de parrainage (L-22, lot L18) : retient le parrain dans la session, puis mène à la
 * création de compte. Code inconnu : même suite, rien n'est révélé.
 */
class ReferralController
{
    public function __invoke(Request $request, Referrals $referrals, string $code): RedirectResponse
    {
        $referrals->remember($request->session(), $code);

        return redirect()->route('client.register');
    }
}
