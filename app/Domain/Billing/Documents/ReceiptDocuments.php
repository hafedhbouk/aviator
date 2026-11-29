<?php

declare(strict_types=1);

namespace App\Domain\Billing\Documents;

use App\Models\Agency;
use App\Models\Company;
use App\Models\Contract;
use App\Models\Customer;
use App\Models\Deposit;
use App\Models\DepositMovement;
use App\Models\Invoice;
use App\Models\Payment;
use App\Models\PaymentAllocation;
use App\Models\PaymentMethod;
use Barryvdh\DomPDF\Facade\Pdf;

/**
 * Reçus en PDF (E-10, F-03, Q56), par dompdf comme les factures : reçu de caution
 * (réception), reçu de restitution, reçu d'encaissement. Documents **non fiscaux** : une
 * caution n'entre pas en chiffre d'affaires (F-07) et un encaissement règle une facture
 * sans en être une. Les reçus de caution portent leur numéro `CAU-AAAA-NNNNN`.
 */
final class ReceiptDocuments
{
    public function depositPdf(Deposit $deposit): string
    {
        return $this->render('pdf.deposit-receipt', $this->depositData($deposit));
    }

    public function refundPdf(DepositMovement $movement): string
    {
        return $this->render('pdf.deposit-refund-receipt', $this->refundData($movement));
    }

    public function paymentPdf(Payment $payment): string
    {
        return $this->render('pdf.payment-receipt', $this->paymentData($payment));
    }

    /**
     * @return array<string, mixed>
     */
    public function depositData(Deposit $deposit): array
    {
        return $this->common($deposit->agency_id, $deposit->customer_id) + [
            'deposit' => $deposit,
            'contractNumber' => Contract::query()->withoutGlobalScopes()->whereKey($deposit->contract_id)->value('number'),
            'method' => PaymentMethod::query()->whereKey($deposit->payment_method_id)->value('name'),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function refundData(DepositMovement $movement): array
    {
        $deposit = Deposit::query()->withoutGlobalScopes()->findOrFail($movement->deposit_id);

        return $this->depositData($deposit) + [
            'movement' => $movement,
            'refundMethod' => PaymentMethod::query()->whereKey($movement->payment_method_id)->value('name'),
            'retentions' => DepositMovement::query()->where('deposit_id', $deposit->id)->where('type', DepositMovement::RETENTION)->get(),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function paymentData(Payment $payment): array
    {
        $allocations = PaymentAllocation::query()->where('payment_id', $payment->id)->get()
            ->map(fn (PaymentAllocation $allocation): array => [
                'number' => Invoice::query()->withoutGlobalScopes()->whereKey($allocation->invoice_id)->value('number'),
                'amount' => $allocation->amount,
            ])->all();

        return $this->common($payment->agency_id, $payment->customer_id) + [
            'payment' => $payment,
            'method' => PaymentMethod::query()->whereKey($payment->payment_method_id)->value('name'),
            'allocations' => $allocations,
            'unallocated' => $payment->isCancelled() ? null : $payment->amount->minus($payment->allocated_amount),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function common(int $agencyId, int $customerId): array
    {
        return [
            'company' => Company::current(),
            'agency' => Agency::query()->find($agencyId),
            'customer' => Customer::query()->withoutGlobalScopes()->find($customerId),
            'unvalidated' => false,
            'fiscalNotice' => false,
        ];
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private function render(string $view, array $data): string
    {
        return Pdf::loadView($view, $data)
            ->setPaper('a5')
            ->setOption(['isRemoteEnabled' => false, 'defaultFont' => 'DejaVu Sans', 'isFontSubsettingEnabled' => true])
            ->output();
    }
}
