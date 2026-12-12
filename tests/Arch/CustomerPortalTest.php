<?php

use App\Models\CustomerAccount;
use Illuminate\Support\Facades\File;

/*
 * Espace client (phase 11, D110) : le code client ne lit aucune donnée métier directement.
 * Il passe par App\Domain\CustomerPortal (portée CustomerOwned, fermée par défaut), seule
 * protection sur ses routes, où AgencyScope ne filtre rien.
 */

/** Espaces de noms du code de l'espace client. */
const CLIENT_NAMESPACES = ['App\Http\Controllers\Client', 'App\Http\Middleware\Client', 'App\Http\Client', 'App\Support\Client'];

/**
 * Modèles de l'application, sauf le compte client lui-même.
 *
 * @return list<string>
 */
function businessModels(): array
{
    // Lu au chargement du fichier, avant le démarrage de l'application : chemin relatif.
    return collect(glob(__DIR__.'/../../app/Models/*.php') ?: [])
        ->map(fn (string $path): string => 'App\\Models\\'.basename($path, '.php'))
        ->reject(fn (string $class): bool => $class === CustomerAccount::class)
        ->values()
        ->all();
}

arch('le code de l\'espace client ne lit aucun modèle métier sans App\Domain\CustomerPortal')
    ->expect(CLIENT_NAMESPACES)
    ->not->toUse(businessModels());

arch('le code de l\'espace client ne dépend ni de Filament ni de la portée par agence')
    ->expect(CLIENT_NAMESPACES)
    ->not->toUse([
        'Filament\Facades', 'Filament\Panel', 'Filament\Resources', 'Filament\Pages',
        'App\Filament', 'App\Support\Agency', 'App\Support\Authorization',
    ]);

arch('le domaine de l\'espace client est en types stricts et sans interface')
    ->expect('App\Domain\CustomerPortal')
    ->toUseStrictTypes()
    ->not->toUse(['Filament', 'Livewire', 'Illuminate\Http']);

it('n\'interroge aucun modèle depuis les vues de l\'espace client', function () {
    $files = [...File::allFiles(resource_path('views/client')), ...File::allFiles(resource_path('views/components/client'))];
    $found = [];

    foreach ($files as $file) {
        if (preg_match('/App\\\\Models\\\\|::query\(|::where\(|::find\(|DB::/', $file->getContents())) {
            $found[] = $file->getRelativePathname();
        }
    }

    expect($found)->toBe([]);
});

it('n\'utilise jamais la garde par défaut dans l\'espace client', function () {
    $files = [
        ...File::allFiles(app_path('Http/Controllers/Client')),
        ...File::allFiles(app_path('Domain/CustomerPortal')),
        ...File::allFiles(resource_path('views/client')),
        ...File::allFiles(resource_path('views/components/client')),
    ];
    $found = [];

    foreach ($files as $file) {
        // auth()->user(), Auth::user(), Auth::id(), $request->user(), request()->user() : garde
        // par défaut. Seul ->guard(CustomerPortal::GUARD)->user() est admis.
        if (preg_match('/auth\(\)->(user|id|check)\(|Auth::(user|id|check)\(|request\(\)->user\(|\$\w+->user\(/', $file->getContents())) {
            $found[] = $file->getRelativePathname();
        }
    }

    expect($found)->toBe([]);
});
