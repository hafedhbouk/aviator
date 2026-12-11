<?php

declare(strict_types=1);

namespace App\Domain\AccountingExport\Journals;

use App\Domain\AccountingExport\ExportMonth;
use App\Domain\AccountingExport\JournalRow;
use App\Enums\AccountingJournal;
use App\Models\LegacyReceivableAllocation;
use App\Models\Payment;
use App\Models\PaymentAllocation;
use App\Support\Money\Money;

/**
 * Journal des encaissements (référentiel §9.2, D71, E17) : encaissements enregistrés, reçus
 * dans le mois. Une ligne par imputation sur une facture, plus une ligne pour la part non
 * imputée (acompte) : paiements partiels et multiples, sans double compte. Seules les
 * imputations faites avant la fin du mois comptent : un mois déjà exporté ne change pas
 * quand un acompte est imputé plus tard (cette imputation tardive n'est dans aucun journal,
 * TODO(Q104) : lettrage par le cabinet par défaut). Devise toujours TND (D26). Les cautions sont dans
 * leur journal, jamais ici (F-07).
 *
 * Imputation sur une créance reprise de l'ancien système (phase 10, D100, Q110) : numéro
 * d'origine suivi de « (ancien système) » dans la colonne du numéro de facture.
 *
 * Identifiants (D74) : `E-<id encaissement>-<id imputation>`, `E-<id>-R<id imputation sur une
 * créance reprise>` et `E-<id>-NI`.
 */
final class PaymentsJournal implements Journal
{
    public function journal(): AccountingJournal
    {
        return AccountingJournal::Payments;
    }

    public function columns(): array
    {
        return ['Date encaissement', 'Numéro facture', 'Agence', 'Client', 'Mode de paiement', 'Référence paiement', 'Montant', 'Devise', 'Caisse', 'Banque'];
    }

    public function rows(ExportMonth $month, ?int $agencyId): array
    {
        $payments = Payment::query()->withoutGlobalScopes()
            ->with([
                'agency', 'paymentMethod', 'customer' => fn ($query) => $query->withoutGlobalScopes(),
                'allocations' => fn ($query) => $query->where('created_at', '<', $month->to)->orderBy('id')
                    ->with(['invoice' => fn ($invoice) => $invoice->withoutGlobalScopes()]),
                'legacyAllocations' => fn ($query) => $query->where('created_at', '<', $month->to)->orderBy('id')
                    ->with(['receivable' => fn ($receivable) => $receivable->withoutGlobalScopes()]),
            ])
            ->where('status', 'recorded')
            ->where('received_at', '>=', $month->from)->where('received_at', '<', $month->to)
            ->when($agencyId !== null, fn ($query) => $query->where('agency_id', $agencyId))
            ->get();

        $rows = [];

        foreach ($payments as $payment) {
            $date = $payment->received_at->toImmutable();
            $cells = fn (?string $invoice, Money $amount): array => [
                $date, $invoice, $payment->agency->name, Customers::fromCustomer($payment->customer)['name'], $payment->paymentMethod->name,
                $payment->reference, $amount, $payment->currency, $payment->cash_session_id !== null ? 'Caisse '.$payment->agency->name : null,
                $payment->bank_name,
            ];
            $allocated = Money::zero();

            foreach ($payment->allocations as $allocation) {
                /** @var PaymentAllocation $allocation */
                $rows[] = new JournalRow('E-'.$payment->id.'-'.$allocation->id, $date, $cells($allocation->invoice->number, $allocation->amount));
                $allocated = $allocated->plus($allocation->amount);
            }

            // Créances reprises (phase 10, D100, Q110) : numéro d'origine, jamais une facture `AVI-`.
            foreach ($payment->legacyAllocations as $allocation) {
                /** @var LegacyReceivableAllocation $allocation */
                $rows[] = new JournalRow('E-'.$payment->id.'-R'.$allocation->id, $date, $cells($allocation->receivable->legacy_number.' (ancien système)', $allocation->amount));
                $allocated = $allocated->plus($allocation->amount);
            }

            $unallocated = $payment->amount->minus($allocated);

            if ($unallocated->isPositive()) {
                $rows[] = new JournalRow('E-'.$payment->id.'-NI', $date, $cells(null, $unallocated));
            }
        }

        return $rows;
    }
}
