<?php

declare(strict_types=1);

namespace App\Http\Controllers\Client\Concerns;

use App\Domain\CustomerPortal\CustomerPortal;
use App\Http\Middleware\Client\ProtectCustomerSession;
use App\Models\CustomerAccount;
use Illuminate\Contracts\Auth\StatefulGuard;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

/**
 * Ouverture et fermeture de la session d'un client (garde « customer »), avec un nouvel
 * identifiant de session à chaque changement (fixation de session).
 */
trait StartsCustomerSession
{
    protected function customerGuard(): StatefulGuard
    {
        return Auth::guard(CustomerPortal::GUARD);
    }

    protected function startCustomerSession(Request $request, CustomerAccount $account): void
    {
        $this->customerGuard()->login($account);
        $request->session()->regenerate();
        ProtectCustomerSession::stamp($request->session(), $account);
    }

    protected function endCustomerSession(Request $request): void
    {
        $this->customerGuard()->logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();
    }
}
