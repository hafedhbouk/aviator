<?php

declare(strict_types=1);

namespace App\Http\Controllers\Client;

use Illuminate\Contracts\View\View;

/**
 * C-Connexion (L-01, L-03) : page de connexion. TODO(L2) : formulaire, garde « customer »,
 * limitation ClientRateLimits::LOGIN et contrôle anti-robots.
 */
class LoginController
{
    public function show(): View
    {
        return view('client.pages.login');
    }
}
