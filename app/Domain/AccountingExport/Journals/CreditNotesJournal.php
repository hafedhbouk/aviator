<?php

declare(strict_types=1);

namespace App\Domain\AccountingExport\Journals;

use App\Domain\AccountingExport\ExportMonth;
use App\Domain\AccountingExport\JournalRow;
use App\Enums\AccountingJournal;
use App\Enums\InvoiceType;
use App\Models\Invoice;
use App\Models\InvoiceTax;

/**
 * Journal des avoirs (référentiel §9.5, D71) : avoirs numérotés, validés dans le mois,
 * montants positifs comme sur le document. Une ligne par code fiscal et taux, plus une
 * ligne de timbre si l'avoir en restitue un. Jamais dans le journal des ventes (Q100).
 *
 * Identifiants (D74) : `AV-<id>-<code>-<taux>` et `AV-<id>-TIMBRE`.
 */
final class CreditNotesJournal implements Journal
{
    public function journal(): AccountingJournal
    {
        return AccountingJournal::CreditNotes;
    }

    public function columns(): array
    {
        return ['Numéro avoir', 'Date', 'Facture initiale', 'Client', 'Agence', 'Motif', 'Montant HT', 'TVA', 'Timbre', 'Total', 'Statut'];
    }

    public function rows(ExportMonth $month, ?int $agencyId): array
    {
        $notes = Invoice::query()->withoutGlobalScopes()
            ->with(['agency', 'taxes', 'creditedInvoice' => fn ($query) => $query->withoutGlobalScopes(), 'customer' => fn ($query) => $query->withoutGlobalScopes()])
            ->where('type', InvoiceType::CreditNote->value)
            ->whereNotNull('number')
            ->where('validated_at', '>=', $month->from)->where('validated_at', '<', $month->to)
            ->when($agencyId !== null, fn ($query) => $query->where('agency_id', $agencyId))
            ->get();

        $rows = [];

        foreach ($notes as $note) {
            $date = ($note->validated_at ?? $note->created_at)->toImmutable();
            $customer = Customers::fromSnapshot($note->customer_snapshot, $note->customer);
            $head = [(string) $note->number, $date, $note->creditedInvoice?->number, $customer['name'], $note->agency->name, $note->credit_reason];

            foreach ($note->taxes->sortBy(fn (InvoiceTax $tax): string => $tax->code.'|'.$tax->rate)->values() as $tax) {
                $rows[] = new JournalRow('AV-'.$note->id.'-'.$tax->code.'-'.SalesJournal::rateKey($tax->rate), $date, [
                    ...$head, $tax->base_amount, $tax->tax_amount, null, $tax->base_amount->plus($tax->tax_amount), $note->status->label(),
                ]);
            }

            if ($note->stamp_duty_amount->isPositive()) {
                $rows[] = new JournalRow('AV-'.$note->id.'-TIMBRE', $date, [
                    ...$head, null, null, $note->stamp_duty_amount, $note->stamp_duty_amount, $note->status->label(),
                ]);
            }
        }

        return $rows;
    }
}
