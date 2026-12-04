<?php

declare(strict_types=1);

namespace App\Filament\Resources\VehicleFinancings;

use App\Enums\FinancingType;
use App\Models\FinancingInstallment;
use App\Models\VehicleFinancing;
use App\Support\Money\Money;
use Carbon\CarbonImmutable;

/**
 * Lecture de la fiche d'un financement (BO-Leasing) : sommes des échéances enregistrées par
 * le domaine (B-12), sans aucun calcul de loyer ni d'intérêt. Les décisions (fin du leasing,
 * pointage) restent celles de SettleFinancing et MarkInstallmentPaid.
 */
final class FinancingBoard
{
    /** @var list<FinancingInstallment> */
    public readonly array $installments;

    public function __construct(public readonly VehicleFinancing $financing)
    {
        $this->installments = array_values($financing->installments()->orderBy('sequence')->get()->all());
    }

    public function isLeasing(): bool
    {
        return $this->financing->type === FinancingType::Leasing;
    }

    public function count(): int
    {
        return count($this->installments);
    }

    public function paidCount(): int
    {
        return count(array_filter($this->installments, fn (FinancingInstallment $i): bool => $i->paid_on !== null));
    }

    public function paidExclTax(): Money
    {
        return $this->sum(fn (FinancingInstallment $i): bool => $i->paid_on !== null);
    }

    public function remainingExclTax(): Money
    {
        return $this->sum(fn (FinancingInstallment $i): bool => $i->paid_on === null);
    }

    /** Apport initial + toutes les échéances HT (montant engagé, sans la valeur résiduelle). */
    public function committedExclTax(): Money
    {
        return ($this->financing->initial_payment_amount ?? Money::zero())->plus($this->sum(fn (): bool => true));
    }

    public function nextDue(): ?FinancingInstallment
    {
        foreach ($this->installments as $installment) {
            if ($installment->paid_on === null) {
                return $installment;
            }
        }

        return null;
    }

    /** Jours restants avant la fin du contrat (négatif si dépassée). */
    public function daysToEnd(): int
    {
        return (int) CarbonImmutable::today()->diffInDays($this->financing->ends_on, false);
    }

    /** Durée du contrat en mois. */
    public function months(): int
    {
        return (int) round($this->financing->starts_on->diffInMonths($this->financing->ends_on->addDay()));
    }

    /**
     * @param  callable(FinancingInstallment): bool  $filter
     */
    private function sum(callable $filter): Money
    {
        return array_reduce(
            array_filter($this->installments, $filter),
            fn (Money $total, FinancingInstallment $i): Money => $total->plus($i->amount_excl_tax),
            Money::zero(),
        );
    }
}
