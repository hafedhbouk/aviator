<?php

declare(strict_types=1);

namespace App\Domain\Billing\Payments;

use App\Domain\Billing\ClosedPeriodGuard;
use App\Domain\Billing\Exceptions\CashException;
use App\Domain\Billing\Exceptions\PaymentException;
use App\Domain\Billing\InvoiceBalance;
use App\Domain\Billing\LegacyReceivables\LegacyReceivableDesk;
use App\Models\CashSession;
use App\Models\Invoice;
use App\Models\Payment;
use App\Models\PaymentAllocation;
use App\Models\PaymentMethod;
use App\Models\User;
use App\Support\Money\Money;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * Annulation d'un encaissement (RG-11, D57) : jamais supprimé, il passe au statut
 * « annulé » avec un motif ; ses imputations ne comptent plus et le statut de paiement
 * des factures concernées est recalculé, sous verrou (encaissement, puis factures dans
 * l'ordre de leurs identifiants). Garde de période sur la date de réception (D53). Un
 * encaissement en espèces d'une caisse clôturée ne s'annule plus (Q55).
 */
final class CancelPayment
{
    public const MIN_REASON_LENGTH = 10;

    public function __construct(private readonly ClosedPeriodGuard $periods) {}

    public function handle(Payment $payment, string $reason, User $actor): Payment
    {
        if (! $actor->can('cancel', $payment)) {
            throw PaymentException::notAllowed();
        }

        $reason = trim($reason);

        if (mb_strlen($reason) < self::MIN_REASON_LENGTH) {
            throw PaymentException::reasonRequired(self::MIN_REASON_LENGTH);
        }

        return DB::transaction(function () use ($payment, $reason, $actor): Payment {
            $locked = Payment::query()->withoutGlobalScopes()->lockForUpdate()->findOrFail($payment->id);

            if ($locked->isCancelled()) {
                throw PaymentException::alreadyCancelled();
            }

            $this->periods->assertOpen($locked->received_at, 'l\'annulation de l\'encaissement');

            // Retenue sur caution (Q51) : elle se rattache à la caution, elle ne s'annule pas ici.
            if (PaymentMethod::query()->whereKey($locked->payment_method_id)->value('code') === PaymentMethod::DEPOSIT_RETENTION) {
                throw PaymentException::retentionPayment();
            }

            // Espèces d'une caisse déjà clôturée : son montant attendu est figé (Q55).
            if ($locked->cash_session_id !== null
                && CashSession::query()->withoutGlobalScopes()->whereKey($locked->cash_session_id)->lockForUpdate()->value('closed_at') !== null) {
                throw CashException::closedSession();
            }

            // Imputations de cet encaissement : créées seulement sous son verrou, déjà tenu ici.
            $allocations = PaymentAllocation::query()->where('payment_id', $locked->id)->get();
            $invoiceIds = $allocations->pluck('invoice_id')->unique()->sort()->values()->all();
            $invoices = Invoice::query()->withoutGlobalScopes()->whereKey($invoiceIds)->orderBy('id')->lockForUpdate()->get();

            $locked->fill([
                'status' => Payment::CANCELLED,
                'cancellation_reason' => mb_substr($reason, 0, 500),
                'cancelled_at' => CarbonImmutable::now(),
                'cancelled_by' => $actor->id,
            ])->save();

            foreach ($invoices as $invoice) {
                $amount = $allocations->where('invoice_id', $invoice->id)
                    ->reduce(fn (Money $sum, PaymentAllocation $allocation): Money => $sum->plus($allocation->amount), Money::zero());
                InvoiceBalance::apply($invoice, $amount->negated());
            }

            // Créances reprises (phase 10, D100) : leur reste dû revient aussi.
            app(LegacyReceivableDesk::class)->reverse($locked);

            return $locked->refresh();
        });
    }
}
