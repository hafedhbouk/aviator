<?php

declare(strict_types=1);

namespace App\Policies;

use App\Enums\ExpenseStatus;
use App\Models\Expense;
use App\Models\User;
use App\Support\Authorization\Permission;

/**
 * Dépenses (G-04, D70) : admin et super admin seulement (cahier §3.1, BO-Depenses).
 * Aucune modification d'une dépense enregistrée ni suppression : une erreur s'annule
 * avec motif, puis se saisit de nouveau (RG-17).
 */
class ExpensePolicy
{
    public function viewAny(User $actor): bool
    {
        return $actor->can(Permission::ExpensesManage->value);
    }

    public function view(User $actor, Expense $expense): bool
    {
        return $actor->can(Permission::ExpensesManage->value);
    }

    public function create(User $actor): bool
    {
        return $actor->can(Permission::ExpensesManage->value);
    }

    public function update(User $actor, Expense $expense): bool
    {
        return false;
    }

    public function cancel(User $actor, Expense $expense): bool
    {
        return $expense->status === ExpenseStatus::Recorded && $actor->can(Permission::ExpensesManage->value);
    }

    public function delete(User $actor, Expense $expense): bool
    {
        return false;
    }

    public function deleteAny(User $actor): bool
    {
        return false;
    }
}
