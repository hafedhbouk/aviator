<?php

use Illuminate\Support\Facades\File;

/*
 * Revue de sécurité (phase 9, lot L17, D93) : la politique de sécurité du contenu garde
 * 'unsafe-inline' pour Livewire et Alpine ; la protection contre l'injection de scripts
 * repose donc sur l'échappement des vues. Toute sortie HTML non échappée est relue et
 * inscrite ici avec sa raison : une sortie ajoutée sans revue fait échouer le test.
 */

/**
 * Sorties Blade {!! … !!} relues : fichier => expressions exactes.
 *
 * @return array<string, list<string>>
 */
function reviewedRawBlade(): array
{
    return [
        // Mentions légales saisies par le super admin : échappées par e(), puis retours à la ligne.
        'filament/invoices/preview.blade.php' => ["nl2br(e(\$issuer['legal_mentions']))"],
        'pdf/invoice.blade.php' => ["nl2br(e(\$issuer['legal_mentions']))"],
        // Variables CSS lues dans le fichier de tokens du dépôt, aucune donnée saisie.
        'pwa/offline.blade.php' => ['$tokens'],
        // Liste d'adresses du dépôt, encodée en JSON avec < et > neutralisés.
        'pwa/service-worker.blade.php' => ['json_encode($precache, JSON_UNESCAPED_SLASHES | JSON_HEX_TAG)'],
    ];
}

/**
 * Fichiers d'app/ qui produisent du HTML non échappé (HtmlString, colonne ->html()) ; chacun
 * échappe les données saisies (e(), {{ }} de Blade, composant x-av.badge) ou n'affiche que
 * du contenu fixe.
 *
 * @return list<string>
 */
function reviewedHtmlBuilders(): array
{
    return [
        'Filament/Concerns/DocumentHeading.php',
        'Filament/Navigation/MainNavigation.php',
        'Filament/Pages/AccountingExportPage.php',
        'Filament/Resources/Contracts/Schemas/ContractInfolist.php',
        'Filament/Resources/Customers/Pages/ViewCustomer.php',
        'Filament/Resources/Customers/Tables/CustomersTable.php',
        'Filament/Resources/VehicleFinancings/Pages/ViewVehicleFinancing.php',
        'Filament/Resources/Vehicles/Schemas/VehicleForm.php',
        'Filament/Support/LocalFontProvider.php',
        'Filament/Tables/StatusColumn.php',
        'Providers/Filament/AdminPanelProvider.php',
    ];
}

it('n\'a de sortie Blade non échappée que celles relues', function () {
    $found = [];

    foreach (File::allFiles(resource_path('views')) as $file) {
        preg_match_all('/\{!!\s*(.+?)\s*!!\}/s', $file->getContents(), $matches);

        if ($matches[1] !== []) {
            $found[str_replace('\\', '/', $file->getRelativePathname())] = $matches[1];
        }
    }
    ksort($found);
    $expected = reviewedRawBlade();
    ksort($expected);

    expect($found)->toBe($expected);
});

it('ne produit du HTML non échappé que dans les fichiers relus', function () {
    $found = collect(File::allFiles(app_path()))
        ->filter(fn (SplFileInfo $file): bool => preg_match('/new\s+HtmlString\b|->html\(\)|->markdown\(\)|->allowHtml\(\)|Str::markdown\(/', $file->getContents()) === 1)
        ->map(fn (SplFileInfo $file): string => str_replace('\\', '/', substr($file->getPathname(), strlen(app_path()) + 1)))
        ->sort()->values()->all();

    expect($found)->toBe(reviewedHtmlBuilders());
});
