<?php

declare(strict_types=1);

namespace App\Domain\CustomerPortal\Booking;

use App\Domain\CustomerPortal\Catalogue\CatalogueCategory;
use App\Domain\Pricing\PriceQuote;
use App\Domain\Tax\TaxBreakdown;
use App\Support\Money\Money;

/**
 * Devis de l'espace client (C-Devis, L-08) : le PriceQuote du comptoir (RG-18) et ce qu'il
 * faut afficher autour, sans aucun identifiant interne.
 *
 * - options : options proposées en ligne (actives, avec un prix et un code fiscal), avec
 *   leur prix unitaire HT et l'état choisi ;
 * - lines : location puis options retenues, montants HT ; dailyAmount : prix journalier de
 *   la location s'il est le même chaque jour, sinon null ;
 * - taxes : décompte du référentiel fiscal validé, ou null avec taxNotice ;
 * - changeDeadlineHours : délai de modification et d'annulation en ligne (D116, Q22).
 */
final readonly class OnlineQuote
{
    /**
     * @param  list<array{code: string, label: string, per_day: bool, unit_amount: Money, selected: bool}>  $options
     * @param  list<array{label: string, amount: Money}>  $lines
     */
    public function __construct(
        public SearchCriteria $criteria,
        public CatalogueCategory $category,
        public array $options,
        public array $lines,
        public ?Money $dailyAmount,
        public Money $totalExcludingTax,
        public ?TaxBreakdown $taxes,
        public ?string $taxNotice,
        public ?Money $deposit,
        public int $changeDeadlineHours,
        public PriceQuote $priceQuote,
    ) {}

    /** Montant à régler à l'agence : net à payer du référentiel s'il existe, sinon le total HT. */
    public function amountDue(): Money
    {
        return $this->taxes === null ? $this->totalExcludingTax : $this->taxes->netToPay;
    }

    /**
     * Codes des options choisies, pour l'adresse du devis.
     *
     * @return list<string>
     */
    public function selectedOptionCodes(): array
    {
        return array_values(array_map(
            fn (array $option): string => $option['code'],
            array_filter($this->options, fn (array $option): bool => $option['selected']),
        ));
    }
}
