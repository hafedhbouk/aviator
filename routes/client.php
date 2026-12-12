<?php

use App\Http\Controllers\Client\AccountController;
use App\Http\Controllers\Client\HomeController;
use App\Http\Controllers\Client\LoginController;
use App\Http\Middleware\Client\AuthenticateCustomer;
use App\Support\Client\ClientRateLimits;
use Illuminate\Support\Facades\Route;

/*
 * Espace client (lot 2, D109), chargé par bootstrap/app.php AVANT les routes du back-office :
 * sur son propre domaine, « / » est l'accueil client et non la redirection vers /admin.
 * Sans domaine (poste de développement), les pages sont servies sous /client.
 *
 * Groupe « client » : cookie de session distinct, CSRF, espace fermé (404) tant que
 * online.enabled est faux, limitation des requêtes par adresse IP. Adresses en français
 * (docs/ui/03-navigation.md §4), noms de routes en « client.* ».
 */
$domain = config('aviator.client.domain');

$group = is_string($domain) && $domain !== ''
    ? Route::domain($domain)
    : Route::prefix((string) config('aviator.client.path'));

$group->middleware(['client', 'throttle:'.ClientRateLimits::PAGES])
    ->name('client.')
    ->group(function (): void {
        Route::get('/', HomeController::class)->name('home');
        Route::get('/connexion', [LoginController::class, 'show'])->name('login');

        Route::middleware(AuthenticateCustomer::class)->group(function (): void {
            Route::get('/compte', AccountController::class)->name('account');
        });
    });
