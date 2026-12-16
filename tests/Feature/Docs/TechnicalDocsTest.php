<?php

/*
 * Phase 10, lot L11 (D106) : index de la documentation technique, cahier de recette et
 * règles de gestion. Les liens de l'index et les fichiers cités comme preuves existent :
 * un test renommé ou un document déplacé fait échouer composer check.
 */

it('ne lie dans l\'index de la documentation technique que des documents qui existent', function () {
    $index = base_path('docs/documentation_technique.md');
    preg_match_all('/\]\(([^)#\s]+)\)/', (string) file_get_contents($index), $links);

    expect($links[1])->not->toBeEmpty();

    foreach ($links[1] as $link) {
        expect(file_exists(dirname($index).'/'.$link))->toBeTrue("Lien cassé dans l'index : {$link}");
    }
});

it('cite comme preuves des tests et du code qui existent (cahier de recette, règles de gestion)', function (string $document, string $testsRoot, string $appRoot) {
    $text = (string) file_get_contents(base_path($document));
    preg_match_all('/`((?:tests\/)?(?:Feature|Arch|Unit)\/[A-Za-z0-9\/]+\.php)`/', $text, $tests);
    preg_match_all('/`((?:Domain|Support|Models|Notifications|Policies|Enums)\/[A-Za-z0-9\/]+(?:\.php|\/))`/', $text, $code);

    expect($tests[1])->not->toBeEmpty();

    foreach ($tests[1] as $test) {
        $path = str_starts_with($test, 'tests/') ? base_path($test) : base_path($testsRoot.$test);
        expect(file_exists($path))->toBeTrue("{$document} cite un test absent : {$test}");
    }

    foreach ($code[1] as $file) {
        expect(file_exists(base_path($appRoot.$file)))->toBeTrue("{$document} cite un fichier absent : {$file}");
    }
})->with([
    'cahier de recette' => ['docs/recette/cahier_de_recette_lot1.md', '', 'app/'],
    'cahier de recette du lot 2' => ['docs/recette/cahier_de_recette_lot2.md', '', 'app/'],
    'règles de gestion' => ['docs/regles_de_gestion.md', 'tests/', 'app/'],
]);

it('couvre dans le cahier de recette chaque scénario du lot 1 (1 à 16, 19, 21)', function () {
    $text = (string) file_get_contents(base_path('docs/recette/cahier_de_recette_lot1.md'));
    preg_match_all('/^\| (\d+) \| /m', $text, $rows);

    expect(array_map('intval', $rows[1]))->toBe([...range(1, 16), 19, 21]);
});
