<?php

declare(strict_types=1);

namespace App\Http\Controllers\Client;

use App\Domain\CustomerPortal\Accounts\CustomerAccounts;
use App\Http\Controllers\Client\Concerns\StartsCustomerSession;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

/**
 * C-Connexion (L-01) : connexion par adresse e-mail ou téléphone et mot de passe ;
 * verrouillage après échecs ; déconnexion.
 */
class LoginController
{
    use StartsCustomerSession;

    public function show(): View
    {
        return view('client.pages.login');
    }

    public function store(Request $request, CustomerAccounts $accounts): RedirectResponse
    {
        $data = $request->validate([
            'login' => ['required', 'string', 'max:190'],
            'password' => ['required', 'string', 'max:128'],
        ], [
            'login.required' => 'Saisissez votre adresse e-mail ou votre numéro de téléphone.',
            'password.required' => 'Saisissez votre mot de passe.',
        ]);

        $outcome = $accounts->attemptLogin((string) $data['login'], (string) $data['password']);

        if ($outcome->isLockedOut()) {
            $minutes = (int) ceil($outcome->lockedForSeconds / 60);

            throw ValidationException::withMessages([
                'form' => "Trop de tentatives. Réessayez dans {$minutes} minute".($minutes > 1 ? 's' : '').'.',
            ]);
        }

        if ($outcome->needsVerification && $outcome->account !== null) {
            $request->session()->put(VerifyEmailController::SESSION_KEY, $outcome->account->email);
            // Mot de passe du compte prouvé à l'instant : une inscription saisie avant ne le remplace pas.
            $request->session()->forget(VerifyEmailController::PENDING_KEY);

            return redirect()->route('client.verification')
                ->with('status', 'Votre adresse e-mail n\'est pas encore vérifiée : un code vient de vous être envoyé.');
        }

        if (! $outcome->succeeded() || $outcome->account === null) {
            throw ValidationException::withMessages([
                'form' => 'Identifiant ou mot de passe incorrect.',
            ]);
        }

        $this->startCustomerSession($request, $outcome->account);

        return redirect()->intended(route('client.account'));
    }

    public function destroy(Request $request): RedirectResponse
    {
        $this->endCustomerSession($request);

        return redirect()->route('client.home');
    }
}
