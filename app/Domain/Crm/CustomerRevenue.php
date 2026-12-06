<?php

declare(strict_types=1);

namespace App\Domain\Crm;

use App\Enums\InvoiceStatus;
use App\Enums\InvoiceType;
use App\Models\Invoice;
use App\Support\Money\Money;
use Carbon\CarbonImmutable;

/**
 * Chiffre d'affaires d'un client sur 12 mois glissants (fiche K-02, carnet K-03, segments
 * D64) : hors taxes des factures et factures complémentaires validées, émises ou créditées
 * (date de validation), net des avoirs validés sur la même période. Une seule règle, pour
 * que la fiche, le carnet et les segments donnent le même montant.
 *
 * Lecture sans AgencyScope : la portée est passée explicitement (null = toutes les agences).
 */
final class CustomerRevenue
{
    public const MONTHS = 12;

    /**
     * @param  list<int>  $customerIds
     * @param  list<int>|null  $agencyIds  agences retenues ; null = les 4 agences
     * @return array<int, Money> chiffre d'affaires par client (zéro si aucun document)
     */
    public function lastTwelveMonths(array $customerIds, ?array $agencyIds = null): array
    {
        if ($customerIds === []) {
            return [];
        }

        return $this->between(CarbonImmutable::now()->subMonths(self::MONTHS), null, $customerIds, $agencyIds);
    }

    /**
     * Même règle sur une période quelconque (statistiques I-19, phase 9) : validation à
     * partir de `$from` et avant `$to` (null : sans borne de fin).
     *
     * @param  list<int>|null  $customerIds  null : tous les clients qui ont un document
     * @param  list<int>|null  $agencyIds  agences retenues ; null = les 4 agences
     * @return array<int, Money> chiffre d'affaires par client (zéro si aucun document)
     */
    public function between(CarbonImmutable $from, ?CarbonImmutable $to, ?array $customerIds = null, ?array $agencyIds = null): array
    {
        $revenue = $customerIds !== null ? array_fill_keys($customerIds, Money::zero()) : [];

        $invoices = Invoice::query()->withoutGlobalScopes()
            ->when($customerIds !== null, fn ($query) => $query->whereIn('customer_id', $customerIds))
            ->whereIn('status', [InvoiceStatus::Validated, InvoiceStatus::Issued, InvoiceStatus::Credited])
            ->where('validated_at', '>=', $from)
            ->when($to !== null, fn ($query) => $query->where('validated_at', '<', $to))
            ->when($agencyIds !== null, fn ($query) => $query->whereIn('agency_id', $agencyIds))
            ->get(['id', 'customer_id', 'type', 'total_excl_tax_amount']);

        foreach ($invoices as $invoice) {
            $amount = $invoice->total_excl_tax_amount;
            $current = $revenue[$invoice->customer_id] ?? Money::zero();

            $revenue[$invoice->customer_id] = $invoice->type === InvoiceType::CreditNote
                ? $current->minus($amount)
                : $current->plus($amount);
        }

        return $revenue;
    }
}
