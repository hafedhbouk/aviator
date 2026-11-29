<?php

declare(strict_types=1);

namespace App\Domain\Rental;

use App\Domain\Billing\Actions\DraftContractInvoice;
use App\Domain\Billing\ContractBilling\ContractBillingPlan;
use App\Domain\Billing\Deposits\DepositDesk;
use App\Enums\ApprovalStatus;
use App\Enums\InvoiceStatus;
use App\Enums\InvoiceType;
use App\Models\ApprovalRequest;
use App\Models\Contract;
use App\Models\ContractExtension;
use App\Models\Deposit;
use App\Models\Invoice;

/**
 * Conditions de clôture d'un contrat (D49, D-11), lues sous le verrou du contrat par
 * CloseContract :
 *
 * - retour validé, aucune approbation en attente (phase 5) ;
 * - facture émise (phase 6) : chaque période du contrat a sa facture de location
 *   **émise** (ou créditée), et aucune facture du contrat n'est encore un brouillon ou
 *   validée sans être émise ;
 * - caution soldée (phase 6) : restituée ou retenue en totalité, sans retenue en attente.
 */
final class ContractClosingConditions
{
    public function __construct(
        private readonly ContractBillingPlan $billing,
        private readonly DepositDesk $deposits,
    ) {}

    /**
     * Motifs qui empêchent la clôture (vide = clôture possible).
     *
     * @return list<string>
     */
    public function failures(Contract $contract): array
    {
        $failures = [];

        if ($contract->returned_at === null) {
            $failures[] = 'retour non validé';
        }

        if ($this->pendingApprovals($contract) > 0) {
            $failures[] = 'une demande d\'approbation attend le super admin';
        }

        $failures = [...$failures, ...$this->invoiceFailures($contract), ...$this->depositFailures($contract)];

        return $failures;
    }

    /**
     * @return list<string>
     */
    private function invoiceFailures(Contract $contract): array
    {
        $rentals = DraftContractInvoice::billedInvoices($contract);

        foreach ($this->billing->periods($contract) as $period) {
            $invoice = $rentals->first(fn (Invoice $invoice): bool => $invoice->period_start?->equalTo($period->startsAt) === true);

            if ($invoice === null) {
                return ['facture de location non établie (période du '.DraftContractInvoice::label($period).')'];
            }
        }

        $pending = Invoice::query()->withoutGlobalScopes()
            ->where('contract_id', $contract->id)
            ->where('type', '!=', InvoiceType::CreditNote)
            ->whereIn('status', [InvoiceStatus::Draft, InvoiceStatus::Validated])
            ->pluck('number')
            ->all();

        if ($pending !== []) {
            $numbers = array_filter($pending, fn ($number): bool => $number !== null);

            return ['facture du contrat non émise'.($numbers === [] ? ' (brouillon en cours)' : ' ('.implode(', ', $numbers).')')];
        }

        return [];
    }

    /**
     * @return list<string>
     */
    private function depositFailures(Contract $contract): array
    {
        $deposit = Deposit::query()->withoutGlobalScopes()->where('contract_id', $contract->id)->first();

        if ($deposit === null) {
            return [];
        }

        if ($this->deposits->pendingRetention($deposit)->isPositive()) {
            return ['une retenue sur la caution attend la décision du super admin'];
        }

        return $deposit->remaining()->isPositive()
            ? ['caution non soldée (reste '.$deposit->remaining()->format().' à restituer ou retenir)']
            : [];
    }

    private function pendingApprovals(Contract $contract): int
    {
        $extensionIds = ContractExtension::query()->where('contract_id', $contract->id)->pluck('id');

        return ApprovalRequest::query()->withoutGlobalScopes()
            ->where('status', ApprovalStatus::Pending->value)
            ->where(function ($query) use ($contract, $extensionIds): void {
                $query->where(fn ($q) => $q->where('subject_type', $contract->getMorphClass())->where('subject_id', $contract->id))
                    ->orWhere(fn ($q) => $q->where('subject_type', (new ContractExtension)->getMorphClass())->whereIn('subject_id', $extensionIds))
                    ->when($contract->discount_approval_id !== null, fn ($q) => $q->orWhere('id', $contract->discount_approval_id));
            })
            ->count();
    }
}
