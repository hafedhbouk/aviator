<?php

declare(strict_types=1);

namespace App\Domain\AccountingExport\Journals;

use App\Domain\AccountingExport\ExportMonth;
use App\Domain\AccountingExport\JournalRow;
use App\Domain\AccountingExport\Percent;
use App\Enums\AccountingJournal;
use App\Enums\InvoiceStatus;
use App\Enums\InvoiceType;
use App\Models\Invoice;
use App\Models\InvoiceLine;
use App\Models\InvoiceTax;
use App\Support\Money\Money;

/**
 * Journal des ventes (référentiel §9.1, D71, H-01) : factures et factures complémentaires
 * numérotées, validées dans le mois. Une ligne par facture **et par code fiscal et taux**
 * (Q82 par défaut), plus une ligne « Timbre fiscal » par facture qui en porte un ; le net à
 * payer de la facture est recopié sur chaque ligne, pour contrôle. Les avoirs sont dans
 * leur propre journal, jamais ici (Q100). Facture annulée sans avoir (E11) : listée avec son
 * statut, pour la continuité des numéros ; ses montants suivent
 * `aviator.exports.cancelled_invoice_amounts` (Q103).
 *
 * Identifiants (D74) : `F-<id>-<code>-<taux>` et `F-<id>-TIMBRE`.
 */
final class SalesJournal implements Journal
{
    public function journal(): AccountingJournal
    {
        return AccountingJournal::Sales;
    }

    public function columns(): array
    {
        return [
            'Date facture', 'Numéro facture', 'Agence', 'Code client', 'Nom client', 'Matricule fiscal', 'Type client',
            'Référence contrat', 'Immatriculation', 'Nature opération', 'Code fiscal', 'Montant HT', 'Taux TVA',
            'Montant TVA', 'Total TTC', 'Timbre', 'Net à payer', 'Statut',
        ];
    }

    public function rows(ExportMonth $month, ?int $agencyId): array
    {
        $invoices = Invoice::query()->withoutGlobalScopes()
            ->with([
                'agency', 'taxes', 'lines',
                'contract' => fn ($query) => $query->withoutGlobalScopes()->with(['vehicle' => fn ($vehicle) => $vehicle->withoutGlobalScopes()]),
                'customer' => fn ($query) => $query->withoutGlobalScopes(),
            ])
            ->whereIn('type', [InvoiceType::Invoice->value, InvoiceType::Supplementary->value])
            ->whereNotNull('number')
            ->where('validated_at', '>=', $month->from)->where('validated_at', '<', $month->to)
            ->when($agencyId !== null, fn ($query) => $query->where('agency_id', $agencyId))
            ->get();

        $rows = [];

        foreach ($invoices as $invoice) {
            array_push($rows, ...$this->invoiceRows($invoice));
        }

        return $rows;
    }

    /**
     * @return list<JournalRow>
     */
    private function invoiceRows(Invoice $invoice): array
    {
        $customer = Customers::fromSnapshot($invoice->customer_snapshot, $invoice->customer);
        $zeroed = $invoice->status === InvoiceStatus::Cancelled && config('aviator.exports.cancelled_invoice_amounts') === 'zero';
        $amount = fn (Money $money): Money => $zeroed ? Money::zero() : $money;
        $date = $invoice->validated_at ?? $invoice->created_at;
        $head = [
            $date, (string) $invoice->number, $invoice->agency->name, Customers::code($invoice->customer_id), $customer['name'],
            $customer['tax_id'], $customer['type'], $invoice->contract?->number, $invoice->contract?->vehicle?->plate_number,
        ];
        $rows = [];

        foreach ($invoice->taxes->sortBy(fn (InvoiceTax $tax): string => $tax->code.'|'.$tax->rate)->values() as $tax) {
            $natures = $invoice->lines->filter(fn (InvoiceLine $line): bool => $line->tax_code_id === $tax->tax_code_id)
                ->map(fn (InvoiceLine $line): string => $line->nature->label())->unique()->sort()->implode(', ');

            $rows[] = new JournalRow('F-'.$invoice->id.'-'.$tax->code.'-'.self::rateKey($tax->rate), $date->toImmutable(), [
                ...$head, $natures, $tax->code, $amount($tax->base_amount), $tax->rate !== null ? new Percent($tax->rate) : null,
                $amount($tax->tax_amount), $amount($tax->base_amount->plus($tax->tax_amount)), null,
                $amount($invoice->total_due_amount), $invoice->status->label(),
            ]);
        }

        if ($invoice->stamp_duty_amount->isPositive()) {
            $rows[] = new JournalRow('F-'.$invoice->id.'-TIMBRE', $date->toImmutable(), [
                ...$head, 'Timbre fiscal', 'TIMBRE', null, null, null, null, $amount($invoice->stamp_duty_amount),
                $amount($invoice->total_due_amount), $invoice->status->label(),
            ]);
        }

        return $rows;
    }

    /**
     * Taux dans l'identifiant : « 19 », « 7.5 » ; « NA » sans taux (exonéré, hors champ).
     */
    public static function rateKey(?string $rate): string
    {
        return $rate === null ? 'NA' : (new Percent($rate))->format('.');
    }
}
