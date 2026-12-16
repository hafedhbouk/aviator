<?php

declare(strict_types=1);

namespace App\Http\Controllers\Client;

use App\Domain\CustomerPortal\Accounts\CustomerAccounts;
use App\Domain\CustomerPortal\Accounts\CustomerPasswordRules;
use App\Domain\CustomerPortal\Accounts\PhoneNumber;
use App\Domain\CustomerPortal\Referral\Referrals;
use App\Http\Controllers\Client\Concerns\StartsCustomerSession;
use App\Settings\OnlineSettings;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

/**
 * C-Connexion, étape 1 (L-01) : création du compte par e-mail ou par téléphone.
 *
 * Fermée tant que les conditions et la politique de confidentialité ne sont pas publiées
 * (online.public_texts_published, Q23, D121) : on ne fait pas accepter un texte absent.
 */
class RegisterController
{
    use StartsCustomerSession;

    public const MODE_PHONE = 'telephone';

    public function __construct(private readonly OnlineSettings $settings) {}

    public function show(Request $request): View
    {
        return view('client.pages.register', [
            'open' => $this->settings->public_texts_published,
            'phone' => $request->query('mode') === self::MODE_PHONE,
        ]);
    }

    public function store(Request $request, CustomerAccounts $accounts, Referrals $referrals): RedirectResponse
    {
        abort_unless($this->settings->public_texts_published, 404);

        $phone = $request->input('mode') === self::MODE_PHONE;
        $data = $request->validate([
            'name' => ['required', 'string', 'min:2', 'max:190'],
            'email' => $phone ? ['prohibited'] : ['required', 'string', 'email:rfc', 'max:190'],
            'phone' => $phone ? ['required', 'string', 'max:32'] : ['prohibited'],
            'password' => CustomerPasswordRules::for($request->string('email')->toString() ?: null, $request->string('name')->toString()),
            'terms' => ['accepted'],
        ], [
            'terms.accepted' => 'Acceptez les conditions de réservation en ligne et la politique de confidentialité pour créer votre compte.',
        ], [
            'name' => 'nom et prénom', 'email' => 'adresse e-mail', 'phone' => 'téléphone', 'password' => 'mot de passe',
        ]);

        if ($phone) {
            $number = PhoneNumber::normalize((string) $data['phone']);

            if ($number === null) {
                throw ValidationException::withMessages(['phone' => 'Saisissez un numéro de téléphone valide, par exemple 98 412 305.']);
            }

            $account = $accounts->registerWithPhone((string) $data['name'], $number, (string) $data['password'], $referrals->pull($request->session()));
            $this->startCustomerSession($request, $account);

            return redirect()->route('client.link', ['etape' => 3])
                ->with('status', 'Votre compte est créé. Votre numéro sera confirmé par l\'agence lors de votre premier passage.');
        }

        $email = CustomerAccounts::normalizeEmail((string) $data['email']);
        $pending = $accounts->registerWithEmail((string) $data['name'], $email, (string) $data['password'], $referrals->pull($request->session()));
        $request->session()->put(VerifyEmailController::SESSION_KEY, $email);
        $request->session()->put(VerifyEmailController::PENDING_KEY, $pending->toArray());

        // Même suite, que l'adresse soit nouvelle ou déjà inscrite (D112).
        return redirect()->route('client.verification');
    }
}
