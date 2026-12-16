<?php

declare(strict_types=1);

namespace App\Http\Controllers\Client;

use App\Domain\CustomerPortal\Accounts\CustomerAccounts;
use App\Domain\CustomerPortal\Accounts\CustomerPasswordRules;
use App\Domain\CustomerPortal\CustomerPortal;
use App\Http\Middleware\Client\ProtectCustomerSession;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/**
 * C-Compte, « Changer mon mot de passe » (L-01) : mot de passe actuel exigé.
 */
class PasswordController
{
    public function edit(): View
    {
        return view('client.pages.change-password');
    }

    public function update(Request $request, CustomerPortal $portal, CustomerAccounts $accounts): RedirectResponse
    {
        $account = $portal->account();
        abort_if($account === null, 403);

        $data = $request->validate([
            'current_password' => ['required', 'string', 'current_password:'.CustomerPortal::GUARD],
            'password' => [...CustomerPasswordRules::for($account->email, $account->name), 'confirmed', 'different:current_password'],
        ], [
            'current_password.current_password' => 'Le mot de passe actuel est incorrect.',
            'password.different' => 'Choisissez un mot de passe différent de l\'actuel.',
        ], ['current_password' => 'mot de passe actuel', 'password' => 'nouveau mot de passe']);

        $accounts->changePassword($account, (string) $data['password']);
        $request->session()->regenerate();
        ProtectCustomerSession::stamp($request->session(), $account);

        return redirect()->route('client.account')->with('status', 'Votre mot de passe est changé.');
    }
}
