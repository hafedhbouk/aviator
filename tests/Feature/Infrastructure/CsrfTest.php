<?php

use Illuminate\Foundation\Http\Middleware\PreventRequestForgery;
use Illuminate\Http\Request;
use Illuminate\Routing\Route as RoutingRoute;
use Illuminate\Session\TokenMismatchException;
use Illuminate\Support\Facades\Route;

/*
 * Revue de sécurité (phase 9, lot L17, D93) : protection contre la falsification de requêtes.
 * Laravel saute la vérification pendant les tests : on prouve donc que chaque route
 * d'écriture passe par le middleware, qu'aucune n'en est exemptée, et que le middleware
 * refuse une requête sans jeton quand ce raccourci des tests est retiré.
 */

it('fait passer chaque route d\'écriture par la protection contre la falsification', function () {
    $writes = collect(Route::getRoutes()->getRoutes())
        // La racine n'est qu'une redirection, toute méthode confondue.
        ->filter(fn (RoutingRoute $route): bool => $route->uri() !== '/'
            && array_diff($route->methods(), ['GET', 'HEAD']) !== []);
    $unprotected = $writes
        ->reject(fn (RoutingRoute $route): bool => in_array(PreventRequestForgery::class, Route::gatherRouteMiddleware($route), true))
        ->map(fn (RoutingRoute $route): string => implode('|', $route->methods()).' '.$route->uri())
        ->values()->all();

    expect($writes)->not->toBeEmpty()
        ->and($unprotected)->toBe([]);
});

it('n\'exempte aucune adresse et garde le jeton obligatoire', function () {
    $middleware = app(PreventRequestForgery::class);
    $excluded = (new ReflectionMethod($middleware, 'getExcludedPaths'))->invoke($middleware);
    $static = fn (string $name): mixed => (new ReflectionProperty(PreventRequestForgery::class, $name))->getValue();

    expect($excluded)->toBe([])
        ->and($static('allowSameSite'))->toBeFalse()
        ->and($static('originOnly'))->toBeFalse();
});

it('refuse une requête d\'écriture sans jeton', function () {
    $middleware = new class(app(), app('encrypter')) extends PreventRequestForgery
    {
        protected function runningUnitTests(): bool
        {
            return false;
        }
    };
    $session = app('session.store');
    $session->start();
    $request = Request::create('/admin/push/essai', 'POST');
    $request->setLaravelSession($session);

    expect(fn () => $middleware->handle($request, fn () => response('écrit')))->toThrow(TokenMismatchException::class);

    // Témoin : la même requête avec le jeton de la session passe.
    $signed = Request::create('/admin/push/essai', 'POST', ['_token' => $session->token()]);
    $signed->setLaravelSession($session);

    expect($middleware->handle($signed, fn () => response('écrit'))->getContent())->toBe('écrit');
});
