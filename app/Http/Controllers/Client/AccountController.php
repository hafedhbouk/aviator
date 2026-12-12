<?php

declare(strict_types=1);

namespace App\Http\Controllers\Client;

use App\Domain\CustomerPortal\CustomerPortal;
use Illuminate\Contracts\View\View;

/**
 * C-Compte (L-03 à L-05) : page du client connecté. Coordonnées, documents, préférences et
 * données personnelles arrivent aux lots L2 à L5.
 */
class AccountController
{
    public function __invoke(CustomerPortal $portal): View
    {
        return view('client.pages.account', ['account' => $portal->account()]);
    }
}
