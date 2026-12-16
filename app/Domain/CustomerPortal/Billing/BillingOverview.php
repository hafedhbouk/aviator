<?php

declare(strict_types=1);

namespace App\Domain\CustomerPortal\Billing;

/**
 * Page « Factures et cautions » (C-Factures, L-16, L-17).
 */
final readonly class BillingOverview
{
    /**
     * @param  list<DepositCard>  $deposits  les plus récentes d'abord
     * @param  list<InvoiceCard>  $invoices  locations en cours (facture à venir), puis factures émises, les plus récentes d'abord
     */
    public function __construct(
        public array $deposits,
        public array $invoices,
    ) {}
}
