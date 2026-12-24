<?php

/*
 * Supports de formation Word et PowerPoint (docs/formation/supports/, générés par
 * scripts/formation/build.sh) : chaque image citée par une source ou par la présentation
 * existe, chaque lien mène à un fichier, et la liste des écrans de captures.json correspond
 * exactement au dossier des captures.
 */

function supportsDir(): string
{
    return base_path('docs/formation/supports');
}

/** @return list<string> */
function trainingSupports(): array
{
    return [
        'guide_utilisateur_agence.md',
        'guide_admin_siege.md',
        'guide_super_admin.md',
        'guide_formateur.md',
    ];
}

/** @return list<string> */
function supportCaptures(): array
{
    $files = array_map(
        fn (string $file): string => basename($file, '.png'),
        glob(supportsDir().'/captures/*.png') ?: [],
    );
    sort($files);

    return $files;
}

it('ne cite dans un support que des images et des fichiers qui existent', function (string $source) {
    $text = (string) file_get_contents(supportsDir().'/'.$source);
    preg_match_all('/\]\(((?!https?:|#)[^)#\s]+)(?:#[^)]*)?\)/', $text, $links);

    expect($text)->toStartWith('# ');

    foreach ($links[1] as $link) {
        expect(file_exists(supportsDir().'/'.$link))->toBeTrue("Lien cassé dans {$source} : {$link}");
    }
})->with(trainingSupports());

it('génère un document pour chaque source, avec le logo de couverture', function () {
    $build = (string) file_get_contents(base_path('scripts/formation/build.sh'));

    foreach (trainingSupports() as $source) {
        expect($build)->toContain('$SRC/'.$source);
    }

    expect(file_exists(supportsDir().'/logo.png'))->toBeTrue();
});

it('ne place dans la présentation que des captures qui existent', function () {
    $deck = (string) file_get_contents(base_path('scripts/formation/deck.js'));
    preg_match_all("/['\"]((?:ag|si|sa)-\d\d-[a-z0-9-]+)['\"]/", $deck, $names);

    expect($names[1])->not->toBeEmpty();
    expect(array_values(array_diff(array_unique($names[1]), supportCaptures())))->toBe([]);
});

it('décrit dans captures.json exactement les captures du dossier', function () {
    /** @var array{accounts: array<string, string>, blur: array<string, list<list<int>>>, pages: array<string, string>} $manifest */
    $manifest = json_decode((string) file_get_contents(base_path('scripts/formation/captures.json')), true, flags: JSON_THROW_ON_ERROR);

    $pages = array_keys($manifest['pages']);
    sort($pages);

    expect($pages)->toBe(supportCaptures());
    expect(array_diff(array_keys($manifest['blur']), $pages))->toBe([]);

    foreach ($manifest['pages'] as $id => $url) {
        expect($url)->toStartWith('/admin');
        expect($manifest['accounts'])->toHaveKey(substr($id, 0, 2));
    }

    // Comptes de la base de développement uniquement (D105 : jamais la recette ni la production).
    foreach ($manifest['accounts'] as $email) {
        expect($email)->toEndWith('@aviator.test');
    }
});
