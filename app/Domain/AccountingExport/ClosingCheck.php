<?php

declare(strict_types=1);

namespace App\Domain\AccountingExport;

/**
 * Résultat d'un contrôle avant clôture (D73) : un contrôle en défaut bloque la clôture.
 * `label` décrit le contrôle réussi, `problem` le défaut ; `items` cite les pièces en
 * cause et `ids` leurs identifiants (au plus quelques-unes), pour l'action directe de
 * BO-Exports.
 */
final readonly class ClosingCheck
{
    /**
     * @param  list<string>  $items
     * @param  list<int>  $ids
     */
    public function __construct(
        public string $key,
        public string $label,
        public int $count,
        public array $items = [],
        public string $problem = '',
        public array $ids = [],
    ) {}

    public function passed(): bool
    {
        return $this->count === 0;
    }

    /**
     * Phrase affichée : le contrôle réussi, ou le défaut et les pièces en cause.
     */
    public function text(): string
    {
        if ($this->passed()) {
            return $this->label;
        }

        $more = $this->count > count($this->items) ? ' …' : '';

        return $this->problem.($this->items !== [] ? ' : '.implode(', ', $this->items).$more : '');
    }
}
