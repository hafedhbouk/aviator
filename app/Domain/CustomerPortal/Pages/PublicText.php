<?php

declare(strict_types=1);

namespace App\Domain\CustomerPortal\Pages;

/**
 * Texte saisi par le super admin (conditions, confidentialité, contact), découpé en blocs :
 * une ligne vide sépare deux paragraphes ; un paragraphe commençant par « # » est un titre.
 * Même règle que les conditions générales du contrat (Réglages, Contrats). Aucun HTML
 * n'est interprété : la vue affiche chaque ligne échappée.
 */
final readonly class PublicText
{
    /**
     * @param  list<array{heading: bool, lines: list<string>}>  $blocks
     */
    private function __construct(public array $blocks) {}

    public static function parse(?string $text): ?self
    {
        if ($text === null || trim($text) === '') {
            return null;
        }

        $blocks = [];

        foreach (preg_split('/\n\s*\n/', str_replace("\r\n", "\n", trim($text))) ?: [] as $block) {
            $block = trim($block);

            if ($block === '') {
                continue;
            }

            $blocks[] = str_starts_with($block, '#')
                ? ['heading' => true, 'lines' => [ltrim($block, "# \t")]]
                : ['heading' => false, 'lines' => array_map(trim(...), explode("\n", $block))];
        }

        return $blocks === [] ? null : new self($blocks);
    }
}
