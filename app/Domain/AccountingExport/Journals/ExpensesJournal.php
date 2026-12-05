<?php

declare(strict_types=1);

namespace App\Domain\AccountingExport\Journals;

use App\Domain\AccountingExport\ExportMonth;
use App\Domain\AccountingExport\JournalRow;
use App\Domain\AccountingExport\Percent;
use App\Enums\AccountingJournal;
use App\Enums\ExpenseStatus;
use App\Models\Expense;

/**
 * Journal des dépenses (référentiel §9.4, D71, E18) : dépenses enregistrées dont le mois
 * d'imputation est le mois exporté (RG-17), une ligne par dépense ; HT, taux, TVA et TTC
 * recopiés de la pièce du fournisseur (D68). Les dépenses annulées n'y figurent pas.
 *
 * Identifiant (D74) : `D-<id dépense>`.
 */
final class ExpensesJournal implements Journal
{
    public function journal(): AccountingJournal
    {
        return AccountingJournal::Expenses;
    }

    public function columns(): array
    {
        return ['Date dépense', 'Numéro pièce', 'Fournisseur', 'Matricule fiscal', 'Agence', 'Catégorie', 'Montant HT', 'Taux TVA', 'Montant TVA', 'Montant TTC', 'Mode de paiement', 'Référence véhicule'];
    }

    public function rows(ExportMonth $month, ?int $agencyId): array
    {
        $expenses = Expense::query()->withoutGlobalScopes()
            ->with(['agency', 'supplier', 'paymentMethod', 'vehicle'])
            ->where('status', ExpenseStatus::Recorded->value)
            ->where('charge_month', $month->from->toDateString())
            ->when($agencyId !== null, fn ($query) => $query->where('agency_id', $agencyId))
            ->get();

        $rows = [];

        foreach ($expenses as $expense) {
            $rows[] = new JournalRow('D-'.$expense->id, $expense->spent_on, [
                $expense->spent_on, $expense->document_number, $expense->supplier?->name, $expense->supplier?->tax_id,
                $expense->agency->name, $expense->nature->label(), $expense->amount_excl_tax, new Percent($expense->tax_rate),
                $expense->tax_amount, $expense->amount_incl_tax, $expense->paymentMethod?->name, $expense->vehicle?->plate_number,
            ]);
        }

        return $rows;
    }
}
