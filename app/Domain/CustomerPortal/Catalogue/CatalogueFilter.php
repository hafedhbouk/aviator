<?php

declare(strict_types=1);

namespace App\Domain\CustomerPortal\Catalogue;

use App\Enums\FuelType;
use App\Enums\Transmission;

/**
 * Filtres et tri de « Nos véhicules » (D133, lot R3), appliqués côté serveur : la page fonctionne
 * sans JavaScript. Lus dans l'adresse ; une valeur inconnue est ignorée, jamais une erreur.
 *
 * - Chaque filtre accepte plusieurs valeurs (cases à cocher), réunies par « ou » ; les filtres
 *   entre eux par « et ». type : codes de catégorie ; boite : manual, automatic ; places : « petit »
 *   (5 places ou moins), « grand » (CatalogueCategory::LARGE_SEATS et plus) ; carburant.
 * - Une catégorie dont la caractéristique n'est pas renseignée n'entre dans aucun filtre de cette
 *   caractéristique : seul ce qui est saisi est promis.
 * - Tri : prix croissant (par défaut), prix décroissant, ou ordre d'affichage du siège.
 */
final readonly class CatalogueFilter
{
    public const SORTS = ['prix' => 'Prix croissant', 'prix-desc' => 'Prix décroissant', 'ordre' => 'Ordre de présentation'];

    public const SEATS = ['petit' => '5 places ou moins', 'grand' => '6 places et plus'];

    /**
     * @param  list<string>  $types
     * @param  list<Transmission>  $transmissions
     * @param  list<string>  $seats
     * @param  list<FuelType>  $fuels
     */
    public function __construct(
        public array $types = [],
        public array $transmissions = [],
        public array $seats = [],
        public array $fuels = [],
        public string $sort = 'prix',
    ) {}

    /**
     * @param  array<string, mixed>  $query
     */
    public static function fromQuery(array $query): self
    {
        $list = fn (string $key): array => array_values(array_filter(
            is_array($query[$key] ?? null) ? $query[$key] : [$query[$key] ?? null],
            fn (mixed $value): bool => is_string($value) && $value !== '',
        ));

        $types = array_values(array_unique(array_map(mb_strtoupper(...), array_filter($list('type'), fn (string $code): bool => preg_match('/^[A-Za-z0-9_-]{2,16}$/', $code) === 1))));
        $fuels = array_values(array_unique(array_filter(array_map(FuelType::tryFrom(...), $list('carburant'))), SORT_REGULAR));
        $transmissions = array_values(array_unique(array_filter(array_map(Transmission::tryFrom(...), $list('boite'))), SORT_REGULAR));
        $seats = array_values(array_unique(array_filter($list('places'), fn (string $value): bool => isset(self::SEATS[$value]))));
        $sort = is_string($query['tri'] ?? null) && isset(self::SORTS[$query['tri']]) ? $query['tri'] : 'prix';

        return new self($types, $transmissions, $seats, $fuels, $sort);
    }

    public function isEmpty(): bool
    {
        return $this->types === [] && $this->transmissions === [] && $this->seats === [] && $this->fuels === [];
    }

    /**
     * @param  list<CatalogueCategory>  $categories  dans l'ordre d'affichage du siège
     * @return list<CatalogueCategory>
     */
    public function apply(array $categories): array
    {
        $kept = array_values(array_filter($categories, $this->accepts(...)));

        if ($this->sort !== 'ordre') {
            // Tri stable : à prix égal, l'ordre d'affichage du siège est gardé.
            usort($kept, fn (CatalogueCategory $a, CatalogueCategory $b): int => $this->sort === 'prix-desc'
                ? $b->fromDailyAmount->compareTo($a->fromDailyAmount)
                : $a->fromDailyAmount->compareTo($b->fromDailyAmount));
        }

        return $kept;
    }

    private function accepts(CatalogueCategory $category): bool
    {
        return ($this->types === [] || in_array($category->code, $this->types, true))
            && ($this->transmissions === [] || ($category->transmission !== null && in_array($category->transmission, $this->transmissions, true)))
            && ($this->seats === [] || ($category->seats !== null && in_array($category->isLarge() ? 'grand' : 'petit', $this->seats, true)))
            && ($this->fuels === [] || ($category->fuel !== null && in_array($category->fuel, $this->fuels, true)));
    }

    /**
     * Paramètres d'adresse de ces filtres (liens « retirer ce filtre », tri).
     *
     * @return array<string, string|list<string>>
     */
    public function query(): array
    {
        return array_filter([
            'type' => $this->types,
            'boite' => array_map(fn (Transmission $transmission): string => $transmission->value, $this->transmissions),
            'places' => $this->seats,
            'carburant' => array_map(fn (FuelType $fuel): string => $fuel->value, $this->fuels),
            'tri' => $this->sort === 'prix' ? null : $this->sort,
        ], fn (mixed $value): bool => $value !== null && $value !== []);
    }

    /**
     * Paramètres d'adresse sans une valeur d'un filtre (lien « retirer ce filtre »).
     *
     * @return array<string, string|list<string>>
     */
    public function queryWithout(string $key, string $value): array
    {
        $query = $this->query();

        if (is_array($query[$key] ?? null)) {
            $query[$key] = array_values(array_filter($query[$key], fn (string $item): bool => $item !== $value));
        }

        return array_filter($query, fn (mixed $item): bool => $item !== []);
    }
}
