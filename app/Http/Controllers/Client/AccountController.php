<?php

declare(strict_types=1);

namespace App\Http\Controllers\Client;

use App\Domain\CustomerPortal\CustomerPortal;
use App\Domain\CustomerPortal\Profile\MyDocuments;
use App\Domain\CustomerPortal\Profile\MyProfile;
use Illuminate\Contracts\View\View;

/**
 * C-Compte (L-03, L-04) : profil du client connecté (MyProfile) et ses pièces (MyDocuments).
 * Notifications (L-20) et données personnelles (L-05) arrivent aux lots L15 et L17.
 */
class AccountController
{
    public function __invoke(CustomerPortal $portal, MyProfile $profile, MyDocuments $documents): View
    {
        $account = $portal->account();
        abort_if($account === null, 404);

        $overview = $profile->overview($account);

        return view('client.pages.account', [
            'account' => $account,
            'profile' => $overview,
            'documents' => $overview->hasRecord ? $documents->cards() : [],
        ]);
    }
}
