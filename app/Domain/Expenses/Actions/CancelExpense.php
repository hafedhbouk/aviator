<?php

declare(strict_types=1);

namespace App\Domain\Expenses\Actions;

use App\Domain\Expenses\Exceptions\ExpenseException;
use App\Enums\ExpenseStatus;
use App\Models\Expense;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * Annule une dépense (G-04, RG-17) : motif obligatoire, jamais de suppression ni de
 * modification ; l'erreur se corrige par une nouvelle saisie. Une dépense annulée ne compte
 * plus dans les coûts ni dans le contrôle des doublons ; elle garde son lien avec
 * l'intervention ou le document d'origine (clé unique, D67) : la saisie corrigée se fait
 * alors depuis BO-Depenses. Admin et super admin (expenses.manage, D70).
 *
 * TODO(L9) : refuser l'annulation d'une dépense d'un mois clos (ClosedPeriodGuard).
 */
final class CancelExpense
{
    public const MIN_REASON_LENGTH = 5;

    public function handle(Expense $expense, string $reason, User $actor): Expense
    {
        $reason = trim($reason);

        if (mb_strlen($reason) < self::MIN_REASON_LENGTH) {
            throw ExpenseException::reasonRequired(self::MIN_REASON_LENGTH);
        }

        return DB::transaction(function () use ($expense, $reason, $actor): Expense {
            $locked = Expense::query()->withoutGlobalScopes()->lockForUpdate()->findOrFail($expense->id);

            if ($locked->status === ExpenseStatus::Cancelled) {
                throw ExpenseException::alreadyCancelled();
            }

            if (! $actor->can('cancel', $locked)) {
                throw ExpenseException::cancellationNotAllowed();
            }

            $locked->fill([
                'status' => ExpenseStatus::Cancelled,
                'cancellation_reason' => $reason,
                'cancelled_at' => CarbonImmutable::now(),
                'cancelled_by' => $actor->id,
            ])->save();

            $expense->setRawAttributes($locked->getAttributes(), true);

            return $locked;
        });
    }
}
