<?php

declare(strict_types=1);

namespace App\Domain\CustomerPortal\Booking;

use App\Domain\CustomerPortal\Catalogue\CatalogueCategory;
use App\Support\Money\Money;

/**
 * Catégorie disponible pour une recherche (C-Resultats) : prix de la période calculé par
 * QuoteCalculator, comme au comptoir (RG-18), sans option.
 *
 * - dailyAmount : prix journalier HT s'il est le même chaque jour, sinon null (période à
 *   cheval sur deux saisons) ;
 * - deposit : caution de la catégorie, ou null si elle est fixée au contrat (Q14).
 */
final readonly class AvailableCategory
{
    public function __construct(
        public CatalogueCategory $category,
        public Money $totalExcludingTax,
        public ?Money $dailyAmount,
        public int $billableDays,
        public ?Money $deposit,
    ) {}
}
