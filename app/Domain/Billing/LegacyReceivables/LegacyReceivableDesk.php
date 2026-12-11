<?php

declare(strict_types=1);

namespace App\Domain\Billing\LegacyReceivables;

use App\Domain\Billing\Exceptions\PaymentException;
use App\Domain\Billing\Payments\PaymentAllocator;
use App\Domain\Billing\Payments\RecordPayment;
use App\Domain\Billing\Payments\UnpaidInvoices;
use App\Enums\ReminderChannel;
use App\Models\Customer;
use App\Models\LegacyReceivable;
use App\Models\LegacyReceivableAllocation;
use App\Models\LegacyReceivableReminder;
use App\Models\Payment;
use App\Models\User;
use App\Support\Money\AmountInput;
use App\Support\Money\Money;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use InvalidArgumentException;

/**
 * Créances reprises de l'ancien système (phase 10, lot L4, D100, Q110) : ce ne sont pas des
 * factures (ni série `AVI-`, ni journal des ventes), mais elles se lisent, s'encaissent et se
 * relancent comme les impayés.
 *
 * - Liste des créances ouvertes dans la portée de l'utilisateur (AgencyScope), ancienneté
 *   depuis l'échéance d'origine (ou la date de la facture d'origine), mêmes tranches que les
 *   factures (UnpaidInvoices::bucket).
 * - Encaissement : enregistré par RecordPayment (mode, caisse pour les espèces, référence),
 *   puis imputé sur la créance sous verrou de l'encaissement puis de la créance :
 *   Σ imputations ≤ montant encaissé et ≤ reste dû. Il figure au journal des encaissements
 *   avec le numéro d'origine de la créance.
 * - Annulation d'un encaissement (CancelPayment) : ses imputations ne comptent plus, le
 *   reste dû de la créance revient (reverse()).
 */
final class LegacyReceivableDesk
{
    public function __construct(private readonly RecordPayment $payments) {}

    /**
     * @return list<array{receivable: LegacyReceivable, remaining: Money, days_overdue: int, bucket: string}>
     */
    public function open(?CarbonImmutable $at = null, ?int $customerId = null): array
    {
        $today = ($at ?? CarbonImmutable::now())->timezone((string) config('app.timezone'))->startOfDay();
        $rows = [];

        $receivables = LegacyReceivable::query()->with(['customer' => fn ($query) => $query->withoutGlobalScopes(), 'agency'])
            ->whereColumn('amount_paid', '<', 'amount_due')
            ->when($customerId !== null, fn ($query) => $query->where('customer_id', $customerId))
            ->orderBy('legacy_date')->orderBy('id')
            ->get();

        foreach ($receivables as $receivable) {
            $due = ($receivable->due_on ?? $receivable->legacy_date)->startOfDay();
            $days = (int) $due->diffInDays($today, false);

            $rows[] = [
                'receivable' => $receivable,
                'remaining' => $receivable->remaining(),
                'days_overdue' => max(0, $days),
                'bucket' => UnpaidInvoices::bucket($days),
            ];
        }

        return $rows;
    }

    /**
     * Encaissement d'une créance reprise : enregistré, puis imputé en entier sur elle.
     *
     * @param  array<string, mixed>  $data  amount, payment_method_id, reference, bank_name, received_at
     */
    public function collect(LegacyReceivable $receivable, array $data, User $actor): Payment
    {
        if (! $actor->can('collect', $receivable)) {
            throw PaymentException::notAllowed();
        }

        return DB::transaction(function () use ($receivable, $data, $actor): Payment {
            $payment = $this->payments->handle([
                'agency_id' => $receivable->agency_id,
                'customer_id' => $receivable->customer_id,
                'payment_method_id' => $data['payment_method_id'] ?? null,
                'amount' => $data['amount'] ?? null,
                'reference' => $data['reference'] ?? null,
                'bank_name' => $data['bank_name'] ?? null,
                'received_at' => $data['received_at'] ?? null,
            ], $actor);

            $this->allocate($payment, $receivable, $payment->amount, $actor);

            return $payment->refresh();
        });
    }

    /**
     * Imputation d'un encaissement (ou de sa part non imputée) sur une créance reprise.
     */
    public function allocate(Payment $payment, LegacyReceivable $receivable, mixed $amount, User $actor): LegacyReceivableAllocation
    {
        if (! $actor->can('allocate', $payment) || ! $actor->can('collect', $receivable)) {
            throw PaymentException::notAllowed();
        }

        try {
            $value = AmountInput::parse($amount instanceof Money ? $amount->toDecimalString() : $amount);
        } catch (InvalidArgumentException $exception) {
            throw PaymentException::invalidInvoice($exception->getMessage());
        }

        if ($value === null || ! $value->isPositive()) {
            throw PaymentException::invalidInvoice('le montant imputé doit être supérieur à zéro.');
        }

        return DB::transaction(function () use ($payment, $receivable, $value, $actor): LegacyReceivableAllocation {
            $locked = Payment::query()->withoutGlobalScopes()->lockForUpdate()->findOrFail($payment->id);

            if ($locked->isCancelled()) {
                throw PaymentException::cancelled();
            }

            $claim = LegacyReceivable::query()->withoutGlobalScopes()->lockForUpdate()->findOrFail($receivable->id);

            if ($claim->customer_id !== $locked->customer_id) {
                throw PaymentException::invalidInvoice("la créance reprise {$claim->legacy_number} n'est pas celle du client de l'encaissement.");
            }

            $unallocated = PaymentAllocator::unallocated($locked);

            if ($value->isGreaterThan($unallocated)) {
                throw PaymentException::paymentExceeded($unallocated->format());
            }

            if ($value->isGreaterThan($claim->remaining())) {
                throw PaymentException::invoiceExceeded($claim->legacy_number, $claim->remaining()->format());
            }

            $allocation = LegacyReceivableAllocation::query()->create([
                'payment_id' => $locked->id,
                'legacy_receivable_id' => $claim->id,
                'amount' => $value,
                'created_by' => $actor->id,
            ]);

            $claim->forceFill(['amount_paid' => $claim->amount_paid->plus($value)])->save();
            $locked->forceFill(['allocated_amount' => $locked->allocated_amount->plus($value)])->save();

            return $allocation;
        });
    }

    /**
     * Encaissement annulé (appelé sous son verrou par CancelPayment) : le reste dû de chaque
     * créance qu'il réglait revient.
     */
    public function reverse(Payment $payment): void
    {
        $allocations = LegacyReceivableAllocation::query()->where('payment_id', $payment->id)->get();
        $ids = $allocations->pluck('legacy_receivable_id')->unique()->sort()->values()->all();

        foreach (LegacyReceivable::query()->withoutGlobalScopes()->whereKey($ids)->orderBy('id')->lockForUpdate()->get() as $claim) {
            $amount = $allocations->where('legacy_receivable_id', $claim->id)
                ->reduce(fn (Money $sum, LegacyReceivableAllocation $allocation): Money => $sum->plus($allocation->amount), Money::zero());
            $claim->forceFill(['amount_paid' => $claim->amount_paid->minus($amount)])->save();
        }
    }

    /**
     * Relance d'une créance reprise (E-08) : canal, date (jamais dans le futur), issue.
     *
     * @param  array<string, mixed>  $data  channel, reminded_at (AAAA-MM-JJ HH:MM, heure de Tunis), outcome
     */
    public function remind(LegacyReceivable $receivable, array $data, User $actor): LegacyReceivableReminder
    {
        if (! $actor->can('remind', $receivable)) {
            throw PaymentException::notAllowed();
        }

        if (! $receivable->remaining()->isPositive()) {
            throw PaymentException::nothingToRemind();
        }

        $validated = Validator::make($data, [
            'channel' => ['required', Rule::enum(ReminderChannel::class)],
            'reminded_at' => ['nullable', 'date'],
            'outcome' => ['nullable', 'string', 'max:2000'],
        ], [], ['channel' => 'canal', 'reminded_at' => 'date de la relance', 'outcome' => 'issue'])->validate();

        $at = blank($validated['reminded_at'] ?? null)
            ? CarbonImmutable::now()
            : CarbonImmutable::parse((string) $validated['reminded_at'], (string) config('app.timezone'));

        if ($at->isFuture()) {
            throw ValidationException::withMessages(['reminded_at' => 'La date de la relance ne peut pas être dans le futur.']);
        }

        return LegacyReceivableReminder::query()->create([
            'legacy_receivable_id' => $receivable->id,
            'channel' => ReminderChannel::from((string) $validated['channel']),
            'reminded_at' => $at,
            'outcome' => blank($validated['outcome'] ?? null) ? null : trim((string) $validated['outcome']),
            'created_by' => $actor->id,
        ]);
    }

    /**
     * @return Collection<int, LegacyReceivableReminder>
     */
    public function history(LegacyReceivable $receivable): Collection
    {
        return LegacyReceivableReminder::query()->with('author')->where('legacy_receivable_id', $receivable->id)
            ->orderByDesc('reminded_at')->orderByDesc('id')->get();
    }

    /**
     * Créances ouvertes d'un client, dans la portée de l'utilisateur (fiche client).
     *
     * @return list<array{receivable: LegacyReceivable, remaining: Money, days_overdue: int, bucket: string}>
     */
    public function forCustomer(Customer $customer): array
    {
        return $this->open(customerId: $customer->id);
    }
}
