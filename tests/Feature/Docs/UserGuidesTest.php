<?php

use App\Domain\Administration\PermissionMatrix;
use App\Models\Agency;
use App\Models\User;
use App\Support\Authorization\Role;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Symfony\Component\Process\Process;

uses(RefreshDatabase::class);

/*
 * Phase 10, lot L9 (D105) : guides utilisateurs de docs/guides/. Les droits et le menu
 * décrits dans chaque guide sont comparés à l'application réelle : la matrice des droits
 * (PermissionMatrix, après aviator:sync-permissions) et le menu rendu pour le profil.
 * Les captures et les liens internes citées existent.
 */

/** @return array<string, array{0: string, 1: Role}> */
function userGuides(): array
{
    return [
        'super admin' => ['docs/guides/guide_super_admin.md', Role::SuperAdmin],
        'admin du siège' => ['docs/guides/guide_admin_siege.md', Role::Admin],
        'utilisateur d\'agence' => ['docs/guides/guide_utilisateur_agence.md', Role::AgencyUser],
    ];
}

function guideBlock(string $guide, string $name): string
{
    $text = (string) file_get_contents(base_path($guide));

    expect(preg_match('/<!-- '.$name.':debut -->\n(.*?)<!-- '.$name.':fin -->/s', $text, $match))->toBe(1, "Bloc « {$name} » absent de {$guide}");

    return $match[1];
}

function guideUser(Role $role): User
{
    return match ($role) {
        Role::AgencyUser => userWithProfile($role, ['agency_id' => Agency::factory()->create(['code' => 'SOU', 'name' => 'Sousse'])->id]),
        default => withTwoFactor(userWithProfile($role)),
    };
}

/**
 * Menu rendu, comme le voit l'utilisateur : « Groupe : entrée, entrée » par groupe.
 *
 * @return list<string>
 */
function guideRenderedMenu(User $user): array
{
    $html = test()->actingAs($user)->get('/admin')->assertOk()->getContent();
    $clean = fn (string $label): string => trim(html_entity_decode(strip_tags((string) preg_replace('/<span class="av-nav-short">.*?<\/span>/s', '', $label))));

    // Découpée à chaque titre de groupe de la barre latérale (seule à en porter).
    $parts = preg_split('/<span class="fi-sidebar-group-label">/', $html) ?: [];
    $lines = [];

    foreach (array_slice($parts, 1) as $part) {
        $label = strstr($part, '</span>', true);
        preg_match_all('/class="fi-sidebar-item-label"\s*>(.*?)<\/span>/s', $part, $items);
        $lines[] = $clean((string) $label).' : '.implode(', ', array_map($clean, $items[1]));
    }

    return $lines;
}

it('décrit pour chaque profil exactement les droits réglés dans l\'application', function (string $guide, Role $role) {
    $this->artisan('aviator:sync-permissions')->assertSuccessful();

    $described = [];

    foreach (explode("\n", trim(guideBlock($guide, 'droits'))) as $line) {
        if (preg_match('/^\| (.+) \| (Oui|Non) \|$/u', $line, $cells) === 1) {
            $described[$cells[1]] = $cells[2] === 'Oui';
        }
    }

    $actual = [];

    foreach (app(PermissionMatrix::class)->rows() as $row) {
        $actual[$row['label']] = $row['roles'][$role->value];
    }

    expect($described)->toBe($actual)
        ->and(array_filter($actual))->not->toBeEmpty();
})->with(userGuides());

it('décrit pour chaque profil exactement le menu affiché', function (string $guide, Role $role) {
    $this->artisan('aviator:sync-permissions')->assertSuccessful();

    $described = array_map(
        fn (string $line): string => trim(substr($line, 2)),
        array_values(array_filter(explode("\n", guideBlock($guide, 'menu')), fn (string $line): bool => str_starts_with($line, '- '))),
    );

    expect($described)->toBe(guideRenderedMenu(guideUser($role)))
        ->and($described)->not->toBeEmpty();
})->with(userGuides());

it('ne cite que des captures, des documents et des titres qui existent', function (string $guide) {
    $text = (string) file_get_contents(base_path($guide));
    preg_match_all('/\]\(((?!https?:)[^)\s]+)\)/', $text, $links);

    expect($links[1])->not->toBeEmpty();

    foreach ($links[1] as $link) {
        [$file, $anchor] = array_pad(explode('#', $link, 2), 2, null);
        $target = $file === '' ? base_path($guide) : dirname(base_path($guide)).'/'.$file;

        expect(file_exists($target))->toBeTrue("Lien cassé dans {$guide} : {$link}");

        if ($anchor !== null) {
            expect(guideAnchors((string) file_get_contents($target)))->toContain($anchor);
        }
    }
})->with(fn (): array => array_map(fn (array $guide): string => $guide[0], userGuides()));

it('convertit chaque guide en page imprimable dont le sommaire mène aux titres (export PDF)', function (string $guide) {
    $target = tempnam(sys_get_temp_dir(), 'aviator-guide-').'.html';

    try {
        $run = new Process([PHP_BINARY, base_path('scripts/lib/guide-html.php'), base_path($guide), $target]);
        $run->mustRun();
        $html = (string) file_get_contents($target);

        preg_match_all('/href="#([^"]+)"/', $html, $links);
        preg_match_all('/ id="([^"]+)"/', $html, $ids);

        expect($links[1])->not->toBeEmpty()
            ->and(array_diff(array_map('rawurldecode', $links[1]), $ids[1]))->toBe([])
            ->and($html)->toContain('<base href="file:///', '<table>', '<img ')
            // Les blocs vérifiés par les tests ne s'impriment pas comme du texte.
            ->and(strip_tags($html))->not->toContain('droits:debut');
    } finally {
        @unlink($target);
    }
})->with(fn (): array => array_map(fn (array $guide): string => $guide[0], userGuides()));

/**
 * Ancres des titres « ## » telles que les calcule GitHub : minuscules, ponctuation retirée,
 * espaces remplacées par des tirets.
 *
 * @return list<string>
 */
function guideAnchors(string $markdown): array
{
    preg_match_all('/^## (.+)$/m', $markdown, $headings);

    return array_map(
        fn (string $heading): string => (string) preg_replace('/\s/u', '-', (string) preg_replace('/[^\p{L}\p{N}\s-]/u', '', mb_strtolower($heading))),
        $headings[1],
    );
}
