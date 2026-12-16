<?php

declare(strict_types=1);

namespace App\Http\Controllers\Client;

use App\Domain\CustomerPortal\Accounts\CustomerAccounts;
use App\Domain\CustomerPortal\Accounts\CustomerPasswordRules;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

/**
 * Mot de passe oublié (L-01) : code à 6 chiffres envoyé à l'adresse d'un compte vérifié,
 * puis nouveau mot de passe. Même message, que l'adresse soit inscrite ou non. Un compte
 * inscrit par téléphone seul s'adresse à l'agence (aucun SMS).
 */
class ForgotPasswordController
{
    public const SESSION_KEY = 'client.reset_email';

    public function show(): View
    {
        return view('client.pages.forgot-password');
    }

    public function send(Request $request, CustomerAccounts $accounts): RedirectResponse
    {
        $data = $request->validate(['email' => ['required', 'string', 'email:rfc', 'max:190']], [], ['email' => 'adresse e-mail']);
        $email = CustomerAccounts::normalizeEmail((string) $data['email']);

        $accounts->requestPasswordReset($email);
        $request->session()->put(self::SESSION_KEY, $email);

        return redirect()->route('client.password.reset')
            ->with('status', 'Si un compte vérifié utilise cette adresse, un code vient de lui être envoyé.');
    }

    public function edit(Request $request): View|RedirectResponse
    {
        $email = $request->session()->get(self::SESSION_KEY);

        return is_string($email)
            ? view('client.pages.reset-password', ['email' => $email])
            : redirect()->route('client.password.request');
    }

    public function update(Request $request, CustomerAccounts $accounts): RedirectResponse
    {
        $email = $request->session()->get(self::SESSION_KEY);

        if (! is_string($email)) {
            return redirect()->route('client.password.request');
        }

        $data = $request->validate([
            'code' => ['required', 'string', 'regex:/^\s*\d{6}\s*$/'],
            'password' => [...CustomerPasswordRules::for($email, null), 'confirmed'],
        ], [
            'code.required' => 'Saisissez le code à 6 chiffres reçu par e-mail.',
            'code.regex' => 'Le code compte 6 chiffres.',
        ], ['password' => 'nouveau mot de passe']);

        if (! $accounts->resetPassword($email, (string) $data['code'], (string) $data['password'])) {
            throw ValidationException::withMessages([
                'code' => 'Code erroné ou expiré. Vérifiez le dernier code reçu, ou demandez-en un nouveau.',
            ]);
        }

        $request->session()->forget(self::SESSION_KEY);

        return redirect()->route('client.login')
            ->with('status', 'Votre mot de passe est changé. Connectez-vous avec le nouveau mot de passe.');
    }
}
