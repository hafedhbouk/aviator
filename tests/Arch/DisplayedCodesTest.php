<?php

use Illuminate\Support\Facades\File;

/*
 * D131 : aucun code interne (exigence, règle, question, décision, phase ou lot) dans un texte
 * affiché. Les commentaires gardent ces références ; les commandes du terminal et le contrôle de
 * l'environnement, lus par le responsable technique seul, aussi.
 */

const INTERNAL_CODE = '/\b(?:RG-\d{2}|[A-L]-\d{2}|[QD]\d{1,3}|N2|phase \d+|lot [LS]?\d+)\b/u';

/**
 * Textes d'un fichier PHP ou Blade, sans ses commentaires.
 *
 * @return list<string>
 */
function displayedTexts(string $path, string $content): array
{
    if (! str_ends_with($path, '.blade.php')) {
        $strings = array_filter(token_get_all($content), fn (array|string $token): bool => is_array($token)
            && in_array($token[0], [T_CONSTANT_ENCAPSED_STRING, T_ENCAPSED_AND_WHITESPACE], true));

        return array_values(array_column($strings, 1));
    }

    // Tracés SVG (« Q23 64 ») et blocs de code commentés à part.
    $text = preg_replace(['/\{\{--.*?--\}\}/s', '/\/\*.*?\*\//s', '/(^|\s)\/\/.*$/m', '/\sd="[^"]*"/'], ' ', $content);

    return explode("\n", (string) $text);
}

it('repère un code dans un texte, pas dans un commentaire', function (): void {
    $found = fn (string $path, string $content): array => array_values(array_filter(
        displayedTexts($path, $content), fn (string $text): bool => preg_match(INTERNAL_CODE, $text) === 1,
    ));

    expect($found('a.php', "<?php // RG-01\n\$a = 'Estimation (C-06)';"))->toBe(["'Estimation (C-06)'"])
        ->and($found('a.blade.php', "{{-- Q47 --}}\n<p>Fournisseurs (G-05)</p>\n<path d=\"M2 Q23 64\"/>"))->toBe(['<p>Fournisseurs (G-05)</p>']);
});

it('n\'affiche aucun code interne', function (): void {
    $faults = [];

    foreach ([...File::allFiles(app_path()), ...File::allFiles(resource_path('views')), ...File::allFiles(lang_path())] as $file) {
        $path = str_replace('\\', '/', $file->getPathname());

        if (str_contains($path, '/app/Console/') || str_contains($path, '/app/Support/Environment/')) {
            continue;
        }

        foreach (displayedTexts($path, $file->getContents()) as $text) {
            if (preg_match(INTERNAL_CODE, $text) === 1) {
                $faults[] = basename($path).' : '.mb_substr(trim($text), 0, 120);
            }
        }
    }

    expect($faults)->toBe([]);
});
