<?php

/*
 * Phase 11, lot L20 : documents de l'espace client. Le guide remis aux clients et la section
 * des agences citent les libellés réels de l'écran : un libellé renommé fait échouer ce test
 * tant que le guide n'est pas mis à jour.
 */

/** @return list<string> libellés en gras d'un texte Markdown */
function boldLabels(string $markdown): array
{
    preg_match_all('/\*\*([^*]+)\*\*/u', $markdown, $bold);

    return array_values(array_unique($bold[1]));
}

it('cite dans le guide du client les libellés de l\'espace client', function () {
    $guide = (string) file_get_contents(base_path('docs/guides/guide_client.md'));
    /** @var array<string, string> $labels */
    $labels = json_decode((string) file_get_contents(base_path('lang/fr.json')), true);
    // Mises en valeur qui ne sont pas des libellés d'écran.
    $emphasis = ['Aucun paiement en ligne : vous réglez à l\'agence, au départ.', 'apportez les originaux'];

    $cited = array_diff(boldLabels($guide), $emphasis);

    expect($cited)->not->toBeEmpty()
        ->and(array_values(array_diff($cited, array_keys($labels))))->toBe([]);
});

it('tient sur une page', function () {
    $words = str_word_count(strip_tags((string) file_get_contents(base_path('docs/guides/guide_client.md'))), 0, 'àâçéèêëîïôûùüœÀÉÈ0123456789');

    expect($words)->toBeLessThan(650);
});

it('cite dans la section des demandes en ligne les libellés du back-office', function () {
    $guide = (string) file_get_contents(base_path('docs/guides/guide_utilisateur_agence.md'));
    preg_match_all('/^\| \*\*.+$/mu', (string) strstr($guide, "\n## 18."), $rows);
    $source = '';

    foreach (['app/Filament', 'resources/views/filament'] as $root) {
        foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator(base_path($root), FilesystemIterator::SKIP_DOTS)) as $file) {
            $source .= str_replace("\\'", "'", (string) file_get_contents($file->getPathname()));
        }
    }

    $cited = boldLabels(implode("\n", $rows[0]));
    expect(count($rows[0]))->toBe(5);

    foreach ($cited as $label) {
        expect(str_contains($source, $label))->toBeTrue("Libellé absent du back-office : {$label}");
    }
});

it('couvre dans le cahier de recette les scénarios du lot 2 (17, 18, 20)', function () {
    preg_match_all('/^\| (\d+) \| /m', (string) file_get_contents(base_path('docs/recette/cahier_de_recette_lot2.md')), $rows);

    expect(array_map('intval', $rows[1]))->toBe([17, 18, 20]);
});
