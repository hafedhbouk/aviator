<?php

declare(strict_types=1);

namespace App\Http\Middleware\Client;

use App\Domain\CustomerPortal\CustomerPortal;
use App\Models\CustomerAccount;
use Closure;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Auth\Middleware\Authenticate;
use Illuminate\Contracts\Auth\StatefulGuard;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Pages réservées aux clients connectés (garde « customer », D109) : un visiteur, ou un
 * utilisateur du back-office (autre garde, autre cookie), est renvoyé vers la connexion
 * client. Un compte fermé est déconnecté.
 */
class AuthenticateCustomer extends Authenticate
{
    /**
     * @param  string  ...$guards  ignorés : seule la garde « customer » vaut ici
     */
    public function handle($request, Closure $next, ...$guards): Response
    {
        $guard = $this->auth->guard(CustomerPortal::GUARD);
        $account = $guard->user();

        if ($account instanceof CustomerAccount && ! $account->isActive() && $guard instanceof StatefulGuard) {
            $guard->logout();
            $request->session()->invalidate();
            $request->session()->regenerateToken();
            $account = null;
        }

        if ($account === null) {
            throw new AuthenticationException('Unauthenticated.', [CustomerPortal::GUARD], $this->redirectTo($request));
        }

        $this->auth->shouldUse(CustomerPortal::GUARD);

        return $next($request);
    }

    protected function redirectTo(Request $request): ?string
    {
        return $request->expectsJson() ? null : route('client.login');
    }
}
