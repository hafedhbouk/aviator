<?php

/*
 * Phase 10, lot L10 : support de formation (docs/formation/). Les liens mènent à des
 * documents et à des titres qui existent ; les exercices sont numérotés sans trou, et le
 * plan de formation en programme chacun dans une séance.
 */

/** @return list<string> */
function trainingDocs(): array
{
    return ['docs/formation/plan_de_formation.md', 'docs/formation/exercices.md'];
}

it('ne lie dans le support de formation que des documents et des titres qui existent', function (string $document) {
    $text = (string) file_get_contents(base_path($document));
    preg_match_all('/\]\(((?!https?:)[^)\s]+)\)/', $text, $links);

    expect($links[1])->not->toBeEmpty();

    foreach ($links[1] as $link) {
        [$file, $anchor] = array_pad(explode('#', $link, 2), 2, null);
        $target = $file === '' ? base_path($document) : dirname(base_path($document)).'/'.$file;

        expect(file_exists($target))->toBeTrue("Lien cassé dans {$document} : {$link}");

        if ($anchor !== null) {
            expect(guideAnchors((string) file_get_contents($target)))->toContain($anchor);
        }
    }
})->with(trainingDocs());

it('numérote les exercices sans trou et programme chacun dans une séance', function () {
    $exercises = (string) file_get_contents(base_path('docs/formation/exercices.md'));
    $plan = (string) file_get_contents(base_path('docs/formation/plan_de_formation.md'));

    preg_match_all('/^### ([ASD])(\d+)\. /m', $exercises, $matches, PREG_SET_ORDER);
    $numbers = [];

    foreach ($matches as [, $prefix, $number]) {
        $numbers[$prefix][] = (int) $number;
    }

    expect(array_keys($numbers))->toBe(['A', 'S', 'D']);

    foreach ($numbers as $prefix => $list) {
        expect($list)->toBe(range(1, count($list)), "Exercices {$prefix} mal numérotés");
    }

    // Le tableau des séances couvre tous les exercices, sans en citer un qui n'existe pas.
    preg_match_all('/\| ([ASD])(\d+) à \1(\d+) \|/', $plan, $ranges, PREG_SET_ORDER);
    $scheduled = [];

    foreach ($ranges as [, $prefix, $from, $to]) {
        $scheduled[$prefix] = array_merge($scheduled[$prefix] ?? [], range((int) $from, (int) $to));
    }

    foreach ($numbers as $prefix => $list) {
        sort($scheduled[$prefix]);
        expect($scheduled[$prefix])->toBe($list, "Séances incomplètes pour les exercices {$prefix}");
    }
});
