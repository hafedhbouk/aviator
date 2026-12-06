<?php

declare(strict_types=1);

namespace App\Domain\Expenses;

use App\Models\Expense;
use App\Support\Files\PrivateFiles;
use Illuminate\Validation\ValidationException;
use InvalidArgumentException;

/**
 * Justificatif d'une dépense (facture ou quittance du fournisseur), contrôlé et rangé sur le
 * disque privé (D21) sous le dossier de la dépense.
 */
final class ExpenseFiles
{
    /**
     * @return string|null chemin définitif, ou null si aucun fichier déposé
     */
    public static function attach(Expense $expense, mixed $file): ?string
    {
        if (is_array($file)) {
            $file = array_values($file)[0] ?? null;
        }

        if (! is_string($file) || $file === '') {
            return null;
        }

        try {
            return PrivateFiles::attach($file, "expenses/{$expense->id}");
        } catch (InvalidArgumentException $exception) {
            throw ValidationException::withMessages(['file' => $exception->getMessage()]);
        }
    }
}
