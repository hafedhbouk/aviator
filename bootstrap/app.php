<?php

use App\Http\Middleware\Client\EnsureOnlineEnabled;
use App\Http\Middleware\Client\ProtectCustomerSession;
use App\Http\Middleware\Client\ScalarInput;
use App\Http\Middleware\Client\UseClientSession;
use App\Http\Middleware\HideBackOfficeOnClientDomain;
use App\Http\Middleware\SearchEngineHeaders;
use App\Http\Middleware\SecurityHeaders;
use Illuminate\Cookie\Middleware\AddQueuedCookiesToResponse;
use Illuminate\Cookie\Middleware\EncryptCookies;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Foundation\Http\HealthCheck;
use Illuminate\Foundation\Http\Middleware\PreventRequestForgery;
use Illuminate\Foundation\Http\Middleware\PreventRequestsDuringMaintenance;
use Illuminate\Http\Request;
use Illuminate\Routing\Middleware\SubstituteBindings;
use Illuminate\Session\Middleware\StartSession;
use Illuminate\Support\Facades\Route;
use Illuminate\View\Middleware\ShareErrorsFromSession;

PreventRequestsDuringMaintenance::except('/up');

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        commands: __DIR__.'/../routes/console.php',
        using: function (): void {
            Route::get('/up', HealthCheck::class);
            // Espace client d'abord (D109) : sur son domaine, « / » est son accueil ; la route
            // « / » du back-office, sans domaine, répondrait sinon à sa place.
            Route::group([], base_path('routes/client.php'));
            Route::middleware('web')->group(base_path('routes/web.php'));
            // Routes publiques hors du groupe « web » : fichiers publics (D21).
            Route::group([], base_path('routes/public.php'));
        },
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->append(SecurityHeaders::class);
        $middleware->append(SearchEngineHeaders::class);
        $middleware->append(HideBackOfficeOnClientDomain::class);

        // Espace client (D109) : groupe propre, avec son cookie de session.
        // Fermé (online.enabled faux) : 404 avant toute session ou tout cookie.
        $middleware->group('client', [
            EnsureOnlineEnabled::class,
            ScalarInput::class,
            UseClientSession::class,
            EncryptCookies::class,
            AddQueuedCookiesToResponse::class,
            StartSession::class,
            ShareErrorsFromSession::class,
            PreventRequestForgery::class,
            ProtectCustomerSession::class,
            SubstituteBindings::class,
        ]);
        $middleware->prependToPriorityList(EncryptCookies::class, UseClientSession::class);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) => $request->is('api/*') || $request->expectsJson(),
        );
    })->create();
