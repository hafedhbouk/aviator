<?php

declare(strict_types=1);

namespace App\Domain\AccountingExport;

use App\Support\Money\Money;
use Carbon\CarbonImmutable;

/**
 * Ligne d'un journal comptable : identifiant stable tiré de l'opération (D74, E20), date de
 * tri, puis les cellules dans l'ordre des colonnes du référentiel (§9). Les cellules restent
 * typées ; leur mise en forme (dates, séparateur décimal) est faite à l'écriture (D72).
 */
final readonly class JournalRow
{
    /**
     * @param  list<string|int|Money|Percent|CarbonImmutable|null>  $cells
     */
    public function __construct(
        public string $id,
        public CarbonImmutable $date,
        public array $cells,
    ) {}

    /**
     * Ordre des lignes (D74) : date, puis identifiant en ordre naturel (`F-2-…` avant `F-10-…`).
     */
    public static function compare(self $a, self $b): int
    {
        return $a->date->getTimestamp() <=> $b->date->getTimestamp() ?: strnatcmp($a->id, $b->id);
    }
}
