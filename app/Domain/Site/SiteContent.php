<?php

declare(strict_types=1);

namespace App\Domain\Site;

/**
 * Contenu d'une page du site public (D127) : titre, introduction, blocs dans l'ordre choisi.
 * Texte simple : aucun HTML n'est interprété, la vue échappe chaque ligne.
 */
final readonly class SiteContent
{
    /** Marque des textes provisoires (Q119) : leur présence empêche la publication. */
    public const PLACEHOLDER = '[À remplacer]';

    /**
     * @param  list<array{title: string, text: string, image: string|null, source: string|null}>  $blocks
     */
    public function __construct(
        public string $title,
        public ?string $intro,
        public array $blocks,
    ) {}

    /**
     * @param  array<string, mixed>  $data
     */
    public static function fromArray(array $data): self
    {
        $blocks = [];

        foreach (is_array($data['blocks'] ?? null) ? $data['blocks'] : [] as $block) {
            if (is_array($block)) {
                $image = $block['image'] ?? null;
                $source = $block['source'] ?? null;
                $blocks[] = [
                    'title' => self::string($block['title'] ?? null),
                    'text' => self::string($block['text'] ?? null),
                    'image' => is_string($image) && $image !== '' ? $image : null,
                    // Source interne des engagements et chiffres (D135) : jamais affichée au visiteur.
                    'source' => is_string($source) && $source !== '' ? $source : null,
                ];
            }
        }

        $intro = self::string($data['intro'] ?? null);

        return new self(self::string($data['title'] ?? null), $intro === '' ? null : $intro, $blocks);
    }

    /**
     * @return array{title: string, intro: string|null, blocks: list<array{title: string, text: string, image: string|null, source: string|null}>}
     */
    public function toArray(): array
    {
        return ['title' => $this->title, 'intro' => $this->intro, 'blocks' => $this->blocks];
    }

    /**
     * @return list<string>
     */
    public function images(): array
    {
        return array_values(array_filter(array_column($this->blocks, 'image')));
    }

    public function hasPlaceholder(): bool
    {
        $texts = [$this->title, (string) $this->intro];

        foreach ($this->blocks as $block) {
            array_push($texts, $block['title'], $block['text'], $block['source'] ?? '');
        }

        return self::containsPlaceholder(...$texts);
    }

    public static function containsPlaceholder(string ...$texts): bool
    {
        foreach ($texts as $text) {
            if (mb_stripos($text, self::PLACEHOLDER) !== false) {
                return true;
            }
        }

        return false;
    }

    private static function string(mixed $value): string
    {
        return is_string($value) ? $value : '';
    }
}
