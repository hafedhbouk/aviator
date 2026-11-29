<?php

declare(strict_types=1);

namespace App\Support\Ui;

use App\Domain\Billing\Deposits\DepositDesk;
use App\Domain\Billing\InvoiceBalance;
use App\Enums\ContractStatus;
use App\Enums\InvoiceStatus;
use App\Enums\InvoiceType;
use App\Enums\PaymentStatus;
use App\Models\Contract;
use App\Models\Deposit;
use App\Models\Invoice;
use Carbon\CarbonImmutable;

/**
 * États affichés qui combinent plusieurs données (docs/ui/02-composants §2, dictionnaire des
 * statuts ; décision C4) : calculés ici à partir des données et des services existants,
 * jamais dans une vue, sans nouvelle règle.
 */
final class StatusPresenter
{
    /** Retard affiché en « Impayée > 30 j » (dictionnaire « invoice.overdue_30 »). */
    public const OVERDUE_DAYS = 30;

    /**
     * Contrat : « ! Retour en retard » si le contrat en cours a dépassé son retour prévu.
     */
    public static function contract(Contract $contract): PresentsStatus
    {
        if ($contract->status === ContractStatus::Active && $contract->ends_at->isPast()) {
            return new StatusDisplay('Retour en retard', '!', Tone::Danger);
        }

        return $contract->status;
    }

    /**
     * Facture : un seul statut affiché (brouillon, validée, partiellement payée, payée,
     * impayée > 30 j, avoir, annulée), à partir du statut du document et de son règlement.
     */
    public static function invoice(Invoice $invoice): PresentsStatus
    {
        if ($invoice->type === InvoiceType::CreditNote) {
            return new StatusDisplay('Avoir', '↺', Tone::Info);
        }

        if (in_array($invoice->status, [InvoiceStatus::Draft, InvoiceStatus::Cancelled, InvoiceStatus::Credited], true)) {
            return $invoice->status;
        }

        if ($invoice->payment_status === PaymentStatus::Paid) {
            return PaymentStatus::Paid;
        }

        if (InvoiceBalance::canReceive($invoice) && InvoiceBalance::remaining($invoice)->isPositive()) {
            $timezone = (string) config('app.timezone');
            $due = $invoice->due_on ?? $invoice->validated_at?->timezone($timezone)->startOfDay();
            $today = CarbonImmutable::now($timezone)->startOfDay();

            if ($due !== null && (int) $due->startOfDay()->diffInDays($today, false) > self::OVERDUE_DAYS) {
                return new StatusDisplay('Impayée > 30 j', '!', Tone::Danger);
            }
        }

        return $invoice->payment_status === PaymentStatus::PartiallyPaid ? PaymentStatus::PartiallyPaid : $invoice->status;
    }

    /**
     * Caution : « ◷ Retenue à approuver » tant qu'une retenue attend le super admin.
     */
    public static function deposit(Deposit $deposit): PresentsStatus
    {
        if (app(DepositDesk::class)->pendingRetention($deposit)->isPositive()) {
            return new StatusDisplay('Retenue à approuver', '◷', Tone::Approval);
        }

        return $deposit->status();
    }
}
