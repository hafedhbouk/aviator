<?php

declare(strict_types=1);

namespace App\Http\Middleware\Client;

use App\Support\Client\HumanCheck;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\Response;

/**
 * Formulaires publics de l'espace client (D111) : un envoi qui échoue au contrôle anti-robots
 * est refusé avec un message neutre, sans dire lequel des contrôles a échoué.
 */
class RejectBots
{
    public function __construct(private readonly HumanCheck $check) {}

    public function handle(Request $request, Closure $next): Response
    {
        if (! $request->isMethodSafe() && ! $this->check->passes($request)) {
            throw ValidationException::withMessages([
                'form' => 'Le formulaire n\'a pas pu être envoyé. Patientez quelques secondes, puis réessayez.',
            ]);
        }

        return $next($request);
    }
}
