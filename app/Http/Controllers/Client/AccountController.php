<?php

declare(strict_types=1);

namespace App\Http\Controllers\Client;

use App\Domain\CustomerPortal\CustomerPortal;
use App\Domain\CustomerPortal\Profile\MyProfile;
use Illuminate\Contracts\View\View;

/**
 * C-Compte (L-03) : profil du client connecté, lu par MyProfile. Documents (L-04),
 * notifications (L-20) et données personnelles (L-05) arrivent aux lots L5, L15 et L17.
 */
class AccountController
{
    public function __invoke(CustomerPortal $portal, MyProfile $profile): View
    {
        $account = $portal->account();
        abort_if($account === null, 404);

        return view('client.pages.account', ['account' => $account, 'profile' => $profile->overview($account)]);
    }
}
