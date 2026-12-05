<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Models\Expense;
use App\Support\Files\PrivateFiles;
use Illuminate\Support\Facades\Gate;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

/**
 * Justificatif d'une dépense (facture ou quittance du fournisseur, G-04), servi depuis le
 * disque privé après la policy de la dépense (expenses.manage, portée de l'agence).
 * Désigné par la dépense, jamais par un chemin ; une dépense hors de portée reçoit 404.
 */
class ExpenseFileController extends Controller
{
    public function __invoke(int $expense): BinaryFileResponse
    {
        $record = Expense::query()->find($expense);

        abort_if($record === null || $record->file_path === null || Gate::denies('view', $record), 404);

        return PrivateFiles::response($record->file_path, "Justificatif de la dépense {$record->id}");
    }
}
