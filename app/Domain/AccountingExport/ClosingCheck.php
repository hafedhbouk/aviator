<?php

declare(strict_types=1);

namespace App\Domain\AccountingExport;

/**
 * Résultat d'un contrôle avant clôture (D73) : un contrôle en défaut bloque la clôture.
 * `items` cite les pièces en cause (au plus quelques-unes), pour l'action directe de
 * BO-Exports.
 */
final readonly class ClosingCheck
{
    /**
     * @param  list<string>  $items
     */
    public function __construct(
        public string $key,
        public string $label,
        public int $count,
        public array $items = [],
    ) {}

    public function passed(): bool
    {
        return $this->count === 0;
    }
}
