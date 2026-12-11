<?php

use App\Http\Controllers\PwaController;
use Illuminate\Support\Facades\Route;

// Pas de page d'accueil publique : le back-office est sous /admin. La page par
// défaut de Laravel n'est plus servie (elle révélait le framework).
Route::redirect('/', '/admin');

// Application installable (J-11, D85) : manifeste, service worker et page « Hors connexion »,
// publics et sans donnée (le navigateur les charge sans session).
Route::controller(PwaController::class)->group(function (): void {
    Route::get('admin/manifest.webmanifest', 'manifest')->name('pwa.manifest');
    Route::get('admin/sw.js', 'serviceWorker')->name('pwa.service-worker');
    Route::get('admin/hors-connexion', 'offline')->name('pwa.offline');
});
