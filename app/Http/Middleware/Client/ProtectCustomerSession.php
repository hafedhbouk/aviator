<?php

declare(strict_types=1);

namespace App\Http\Middleware\Client;

use App\Domain\CustomerPortal\CustomerPortal;
use App\Models\CustomerAccount;
use Closure;
use Illuminate\Contracts\Auth\Factory as AuthFactory;
use Illuminate\Contracts\Auth\StatefulGuard;
use Illuminate\Contracts\Session\Session;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Session d'un client connecté (revue L19), sur toutes les pages de l'espace client :
 *
 * - la session porte une empreinte du mot de passe en cours ; mot de passe changé ou
 *   réinitialisé ailleurs, elle ne correspond plus et la session est fermée ;
 * - aucune page d'un client connecté n'est gardée en cache (téléphone ou poste partagé :
 *   le bouton « retour » ne montre plus rien après la déconnexion).
 */
class ProtectCustomerSession
{
    public const SESSION_KEY = 'client.password_stamp';

    public function __construct(private readonly AuthFactory $auth) {}

    public function handle(Request $request, Closure $next): Response
    {
        $guard = $this->auth->guard(CustomerPortal::GUARD);
        $account = $guard->user();

        if ($account instanceof CustomerAccount && $guard instanceof StatefulGuard) {
            $stored = $request->session()->get(self::SESSION_KEY);

            if ($stored === null) {
                self::stamp($request->session(), $account);
            } elseif (! is_string($stored) || ! hash_equals(self::fingerprint($account), $stored)) {
                $guard->logout();
                $request->session()->invalidate();
                $request->session()->regenerateToken();
            }
        }

        /** @var Response $response */
        $response = $next($request);

        // Un fichier servi porte déjà son propre « no-store ».
        if (($account !== null || $guard->user() !== null) && ! $response->headers->hasCacheControlDirective('no-store')) {
            $response->headers->set('Cache-Control', 'no-store, private');
        }

        return $response;
    }

    /** À l'ouverture de la session et après un changement de mot de passe dans cette session. */
    public static function stamp(Session $session, CustomerAccount $account): void
    {
        $session->put(self::SESSION_KEY, self::fingerprint($account));
    }

    private static function fingerprint(CustomerAccount $account): string
    {
        return hash_hmac('sha256', (string) $account->getAuthPassword(), (string) config('app.key'));
    }
}
