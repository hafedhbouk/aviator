<?php

use Illuminate\Support\Facades\File;
use Illuminate\Support\Str;

/*
 * Accessibilité de l'espace client (docs/ui/05-accessibilite.md §5, phase 11, lot L19) : une
 * cible tactile mesure au moins 44 px (« h-11 »). Les mesures au navigateur et le contrôle axe
 * sont dans docs/securite/revue_phase_11.md ; ce test empêche seulement un retour en arrière.
 */

/** Liens dans le fil d'une phrase : WCAG 2.2 (2.5.8) les dispense de taille minimale. */
const INLINE_LINKS = ['voir le détail', '$other->city'];

it('garde une hauteur de 44 px aux liens et boutons de l\'espace client', function () {
    $files = [...File::allFiles(resource_path('views/client')), ...File::allFiles(resource_path('views/components/client'))];
    $small = [];

    foreach ($files as $file) {
        foreach (explode("\n", $file->getContents()) as $index => $line) {
            $underlined = preg_match('/<a [^\n]*underline-offset-2/', $line) === 1 && ! str_contains($line, 'min-h-11')
                && ! Str::contains($line, INLINE_LINKS);
            $short = preg_match('/(?<![:\w-])(min-)?h-(8|9|10) (cursor-pointer )?items-center/', $line) === 1;

            if ($underlined || $short) {
                $small[] = $file->getRelativePathname().':'.($index + 1);
            }
        }
    }

    expect($files)->not->toBeEmpty()->and($small)->toBe([]);
});

it('donne un titre h1 à chaque page de l\'espace client', function () {
    $missing = collect(File::allFiles(resource_path('views/client/pages')))
        ->reject(fn ($file): bool => preg_match('/<h1|x-client\.form-card|x-av\.state page /', $file->getContents()) === 1)
        ->map(fn ($file): string => $file->getRelativePathname())->values()->all();

    expect($missing)->toBe([]);
});
