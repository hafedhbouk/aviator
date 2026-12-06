<?php

declare(strict_types=1);

namespace App\Domain\Expenses;

use App\Enums\ExpenseStatus;
use App\Models\Expense;
use App\Support\Money\Money;
use Illuminate\Database\Eloquent\Builder;

/**
 * Lecture des dépenses d'une période (BO-Depenses, G-04, G-05) : par mois d'imputation
 * (RG-17), agence et fournisseur, dans la portée de l'utilisateur. Les totaux sont en HT
 * (Q57, par défaut) et ne comptent que les dépenses enregistrées : une dépense annulée
 * reste listée mais ne compte plus.
 */
final class ExpenseLedger
{
    /**
     * @return Builder<Expense>
     */
    public function query(ExpensePeriod $period, ?int $agencyId = null, ?int $supplierId = null): Builder
    {
        return $this->scope(Expense::query(), $period, $agencyId, $supplierId);
    }

    /**
     * Restreint une requête de dépenses à la période, à l'agence et au fournisseur choisis.
     *
     * @param  Builder<Expense>  $query
     * @return Builder<Expense>
     */
    public function scope(Builder $query, ExpensePeriod $period, ?int $agencyId = null, ?int $supplierId = null): Builder
    {
        return $query
            ->whereBetween('charge_month', [$period->from->toDateString(), $period->to->toDateString()])
            ->when($agencyId !== null, fn (Builder $query) => $query->where('agency_id', $agencyId))
            ->when($supplierId !== null, fn (Builder $query) => $query->where('supplier_id', $supplierId));
    }

    public function total(ExpensePeriod $period, ?int $agencyId = null, ?int $supplierId = null): Money
    {
        return $this->sum($this->query($period, $agencyId, $supplierId)->where('status', ExpenseStatus::Recorded->value));
    }

    /**
     * Total HT par fournisseur sur la période.
     *
     * @return array<int, Money> clé : id du fournisseur
     */
    public function bySupplier(ExpensePeriod $period, ?int $agencyId = null): array
    {
        $totals = [];

        foreach ($this->query($period, $agencyId)->where('status', ExpenseStatus::Recorded->value)->whereNotNull('supplier_id')
            ->get(['supplier_id', 'amount_excl_tax']) as $expense) {
            $key = (int) $expense->supplier_id;
            $totals[$key] = ($totals[$key] ?? Money::zero())->plus($expense->amount_excl_tax);
        }

        return $totals;
    }

    /**
     * @param  Builder<Expense>  $query
     */
    private function sum(Builder $query): Money
    {
        $total = Money::zero();

        foreach ($query->get(['amount_excl_tax']) as $expense) {
            $total = $total->plus($expense->amount_excl_tax);
        }

        return $total;
    }
}
