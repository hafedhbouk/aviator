<?php

declare(strict_types=1);

namespace App\Http\Controllers\Client;

use App\Domain\CustomerPortal\Accounts\CustomerAccounts;
use App\Domain\CustomerPortal\Accounts\PendingRegistration;
use App\Http\Controllers\Client\Concerns\StartsCustomerSession;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

/**
 * C-Connexion, étape 2 (L-01) : code à 6 chiffres reçu par e-mail, valable 15 minutes.
 * L'adresse en attente est gardée dans la session, jamais dans l'adresse de la page.
 */
class VerifyEmailController
{
    use StartsCustomerSession;

    public const SESSION_KEY = 'client.pending_email';

    /** Inscription saisie dans cette session (PendingRegistration), reprise avec le bon code. */
    public const PENDING_KEY = 'client.pending_registration';

    public function show(Request $request): View|RedirectResponse
    {
        $email = $request->session()->get(self::SESSION_KEY);

        if (! is_string($email)) {
            return redirect()->route('client.register');
        }

        return view('client.pages.verify', ['email' => $email]);
    }

    public function verify(Request $request, CustomerAccounts $accounts): RedirectResponse
    {
        $email = $request->session()->get(self::SESSION_KEY);

        if (! is_string($email)) {
            return redirect()->route('client.register');
        }

        $data = $request->validate(['code' => ['required', 'string', 'regex:/^\s*\d{6}\s*$/']], [
            'code.required' => 'Saisissez le code à 6 chiffres reçu par e-mail.',
            'code.regex' => 'Le code compte 6 chiffres.',
        ]);

        $account = $accounts->verifyEmail(
            $email,
            (string) $data['code'],
            PendingRegistration::fromSession($request->session()->get(self::PENDING_KEY), $email),
        );

        if ($account === null) {
            throw ValidationException::withMessages([
                'code' => 'Code erroné ou expiré. Vérifiez le dernier code reçu, ou demandez-en un nouveau.',
            ]);
        }

        $request->session()->forget([self::SESSION_KEY, self::PENDING_KEY]);
        $this->startCustomerSession($request, $account);

        // Étape 3, facultative : « Déjà client d'une agence ? » (L-02), sauf retour à un devis.
        return redirect()->intended(route('client.link', ['etape' => 3]))->with('status', 'Votre adresse e-mail est vérifiée.');
    }

    public function resend(Request $request, CustomerAccounts $accounts): RedirectResponse
    {
        $email = $request->session()->get(self::SESSION_KEY);

        if (is_string($email)) {
            $accounts->resendVerification($email);
        }

        return redirect()->route('client.verification')
            ->with('status', 'Si un code était attendu pour cette adresse, un nouveau code vient d\'être envoyé.');
    }
}
