<?php

declare(strict_types=1);

namespace App\Filament\Pages\Cash;

use App\Domain\Billing\Cash\CashRegister;
use App\Filament\Resources\Contracts\ContractResource;
use App\Filament\Resources\Invoices\InvoiceResource;
use App\Models\CashSession;
use App\Models\CreditNoteSettlement;
use App\Models\Deposit;
use App\Models\DepositMovement;
use App\Models\Payment;
use App\Models\PaymentAllocation;
use App\Support\Money\Money;
use App\Support\Ui\Format;
use Carbon\CarbonImmutable;

/**
 * Données de la caisse du jour d'une agence (BO-Caisse, E-06, E-09) : lecture seule, mêmes
 * enregistrements que CashRegister (encaissements, cautions, remboursements). Le montant
 * attendu vient de CashRegister::expected() ; aucune règle ici.
 */
final class CashDayBoard
{
    private CarbonImmutable $start;

    private CarbonImmutable $end;

    public function __construct(private readonly int $agencyId, private readonly CarbonImmutable $day)
    {
        $this->start = $day->startOfDay()->utc();
        $this->end = $day->endOfDay()->utc();
    }

    public function session(): ?CashSession
    {
        return CashSession::query()->where('agency_id', $this->agencyId)
            ->where('business_date', CashRegister::businessDate($this->day))->first();
    }

    /**
     * Encaissements du jour, hors annulés.
     *
     * @return list<array{time: string, customer: string, document: string, url: ?string, method: string, code: string, amount: Money}>
     */
    public function payments(): array
    {
        return Payment::query()->with(['customer', 'paymentMethod', 'reservation', 'allocations.invoice'])
            ->where('agency_id', $this->agencyId)
            ->where('status', Payment::RECORDED)
            ->whereBetween('received_at', [$this->start, $this->end])
            ->orderBy('received_at')->get()
            ->map(function (Payment $payment): array {
                $allocation = $payment->allocations->first();

                return [
                    'time' => Format::time($payment->received_at),
                    'customer' => $payment->customer->displayName(),
                    'document' => $allocation instanceof PaymentAllocation
                        ? ($allocation->invoice->number ?? 'Facture')
                        : ($payment->reservation !== null ? 'Acompte '.$payment->reservation->number : 'Acompte'),
                    'url' => $allocation instanceof PaymentAllocation ? InvoiceResource::getUrl('view', ['record' => $allocation->invoice]) : null,
                    'method' => $payment->paymentMethod->name,
                    'code' => $payment->paymentMethod->code,
                    'amount' => $payment->amount,
                ];
            })->values()->all();
    }

    /**
     * Total encaissé par mode de paiement (tuiles), hors cautions.
     *
     * @param  list<array{method: string, amount: Money}>  $payments
     * @return list<array{method: string, total: Money, count: int}>
     */
    public function byMethod(array $payments): array
    {
        $tiles = [];
        foreach ($payments as $payment) {
            $tiles[$payment['method']] ??= ['method' => $payment['method'], 'total' => Money::zero(), 'count' => 0];
            $tiles[$payment['method']]['total'] = $tiles[$payment['method']]['total']->plus($payment['amount']);
            $tiles[$payment['method']]['count']++;
        }

        return array_values($tiles);
    }

    /**
     * Mouvements de cautions du jour (suivis à part, hors chiffre d'affaires, F-07).
     *
     * @return list<array{time: string, customer: string, label: string, url: string, method: string, amount: string, in: bool}>
     */
    public function depositMovements(): array
    {
        $rows = [];

        foreach (Deposit::query()->with(['contract.customer', 'paymentMethod'])->where('agency_id', $this->agencyId)->whereBetween('received_at', [$this->start, $this->end])->get() as $deposit) {
            $rows[] = [
                'at' => $deposit->received_at, 'time' => Format::time($deposit->received_at),
                'customer' => $deposit->contract->customer->displayName(),
                'label' => 'Caution '.$deposit->contract->number,
                'url' => ContractResource::getUrl('view', ['record' => $deposit->contract]),
                'method' => $deposit->paymentMethod->name,
                'amount' => '+'.$deposit->amount_received->format(),
                'in' => true,
            ];
        }

        $movements = DepositMovement::query()->with(['deposit.contract.customer'])
            ->whereHas('deposit', fn ($query) => $query->where('agency_id', $this->agencyId))
            ->whereBetween('created_at', [$this->start, $this->end])->get();

        foreach ($movements as $movement) {
            $rows[] = [
                'at' => CarbonImmutable::instance($movement->created_at),
                'time' => Format::time($movement->created_at),
                'customer' => $movement->deposit->contract->customer->displayName(),
                'label' => ($movement->type === DepositMovement::REFUND ? 'Restitution ' : 'Retenue ').$movement->deposit->contract->number,
                'url' => ContractResource::getUrl('view', ['record' => $movement->deposit->contract]),
                'method' => $movement->type === DepositMovement::REFUND ? 'Restitution' : 'Retenue',
                'amount' => "\u{2212}".$movement->amount->format(),
                'in' => false,
            ];
        }

        usort($rows, fn (array $a, array $b): int => $a['at'] <=> $b['at']);

        return array_map(fn (array $row): array => array_diff_key($row, ['at' => true]), $rows);
    }

    /**
     * Détail des espèces de la caisse (carte de clôture) ; total = CashRegister::expected().
     *
     * @return array{opening: Money, paymentsIn: Money, refundsOut: Money, depositsIn: Money, depositsOut: Money, expected: Money}
     */
    public function cash(CashSession $session): array
    {
        $sum = fn ($items, string $field): Money => $items->reduce(fn (Money $total, $item): Money => $total->plus($item->{$field}), Money::zero());

        return [
            'opening' => $session->opening_amount,
            'paymentsIn' => $sum(Payment::query()->where('cash_session_id', $session->id)->where('status', Payment::RECORDED)->get(), 'amount'),
            'refundsOut' => $sum(CreditNoteSettlement::query()->where('cash_session_id', $session->id)->get(), 'amount'),
            'depositsIn' => $sum(Deposit::query()->where('cash_session_id', $session->id)->get(), 'amount_received'),
            'depositsOut' => $sum(DepositMovement::query()->where('cash_session_id', $session->id)->where('type', DepositMovement::REFUND)->get(), 'amount'),
            'expected' => $session->expected_amount ?? CashRegister::expected($session),
        ];
    }
}
