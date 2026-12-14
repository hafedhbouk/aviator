<?php

use Illuminate\Support\Facades\File;
use Tests\Support\BladeLiterals;

/*
 * L-24, Q5 (lot L16) : espace client en français, libellés dans lang/fr.json pour qu'une langue
 * s'ajoute sans toucher aux vues (lang/en.json, lang/ar.json). Aucun texte écrit en dur dans
 * les vues de l'espace client ; chaque clé utilisée figure dans lang/fr.json.
 */

/**
 * @return array<string, string> chemin relatif => contenu
 */
function clientViews(): array
{
    $views = [];

    foreach ([resource_path('views/client'), resource_path('views/components/client')] as $directory) {
        foreach (File::allFiles($directory) as $file) {
            $views[str_replace(base_path().DIRECTORY_SEPARATOR, '', $file->getPathname())] = $file->getContents();
        }
    }

    ksort($views);

    return $views;
}

/**
 * @return array<string, string>
 */
function frenchLabels(): array
{
    /** @var array<string, string> $labels */
    $labels = json_decode((string) file_get_contents(lang_path('fr.json')), true, flags: JSON_THROW_ON_ERROR);

    return $labels;
}

it('repère un texte écrit en dur, dans le texte, les attributs et le code de la vue', function () {
    expect(BladeLiterals::literals('<p class="text-body">Bonjour</p>'))->toBe(['Bonjour'])
        ->and(BladeLiterals::literals('<input placeholder="Votre message…">'))->toBe(['attribut : Votre message…'])
        ->and(BladeLiterals::literals('<p>{{ __(\'Bonjour\') }}</p><x-av.state :title="__(\'Vide\')" />'))->toBe([])
        ->and(BladeLiterals::codeStrings('{{ $x ? \'Mon compte\' : \'\' }}'))->toBe(['Mon compte'])
        ->and(BladeLiterals::codeStrings('<x-a :subtitle="$n.\' ou similaire\'" />'))->toBe([' ou similaire'])
        ->and(BladeLiterals::codeStrings('<a @class([\'flex items-center\', \'text-white\' => $on])>'))->toBe([])
        ->and(BladeLiterals::codeStrings('@method(\'PUT\') {{ route(\'client.account\') }}'))->toBe([]);
});

it('n\'écrit aucun texte en dur dans les vues de l\'espace client', function () {
    $found = [];

    foreach (clientViews() as $path => $source) {
        foreach ([...BladeLiterals::literals($source), ...BladeLiterals::codeStrings($source)] as $literal) {
            $found[] = "{$path} : {$literal}";
        }
    }

    expect($found)->toBe([]);
});

it('trouve dans lang/fr.json chaque libellé de l\'espace client', function () {
    $labels = frenchLabels();
    $sources = clientViews();

    foreach ([app_path('Http/Client'), app_path('Http/Controllers/Client')] as $directory) {
        foreach (File::allFiles($directory) as $file) {
            $sources[$file->getPathname()] = $file->getContents();
        }
    }

    $missing = [];

    foreach ($sources as $path => $source) {
        foreach (BladeLiterals::translationKeys($source) as $key) {
            if (! array_key_exists($key, $labels)) {
                $missing[] = "{$path} : {$key}";
            }
        }
    }

    expect($missing)->toBe([]);
});

it('garde dans chaque libellé français les variables de sa clé', function () {
    foreach (frenchLabels() as $key => $label) {
        preg_match_all('/:([a-z_0-9]+)/', $key, $placeholders);

        expect($label)->toBeString()->not->toBe('');

        foreach ($placeholders[1] as $name) {
            expect($label)->toContain(':'.$name);
        }
    }
});
