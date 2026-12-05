<?php

declare(strict_types=1);

namespace App\Domain\AccountingExport;

use App\Enums\ExpenseStatus;
use App\Enums\InvoiceStatus;
use App\Models\CashSession;
use App\Models\Expense;
use App\Models\Invoice;
use App\Support\Sequences\Series;

/**
 * Contrôles avant la clôture d'une période (H-06, D73), sur les 4 agences : factures en
 * brouillon créées dans le mois, caisses du mois non clôturées, trou de numérotation des
 * factures et des avoirs numérotés jusqu'à la fin du mois, dépense du mois sans mois
 * d'imputation. Lecture seule ; tout contrôle en défaut bloque la clôture.
 */
final class ClosingChecks
{
    public const DRAFT_INVOICES = 'draft_invoices';

    public const OPEN_CASH_SESSIONS = 'open_cash_sessions';

    public const INVOICE_GAPS = 'invoice_gaps';

    public const CREDIT_NOTE_GAPS = 'credit_note_gaps';

    public const EXPENSES_WITHOUT_MONTH = 'expenses_without_month';

    /** Pièces citées au plus par contrôle. */
    private const SAMPLE = 10;

    /**
     * @return list<ClosingCheck>
     */
    public function run(ExportMonth $month): array
    {
        return [
            $this->draftInvoices($month),
            $this->openCashSessions($month),
            $this->gaps($month, Series::Invoice, self::INVOICE_GAPS, 'Numérotation des factures continue'),
            $this->gaps($month, Series::CreditNote, self::CREDIT_NOTE_GAPS, 'Numérotation des avoirs continue'),
            $this->expensesWithoutMonth($month),
        ];
    }

    /**
     * @return list<ClosingCheck>
     */
    public function failures(ExportMonth $month): array
    {
        return array_values(array_filter($this->run($month), fn (ClosingCheck $check): bool => ! $check->passed()));
    }

    private function draftInvoices(ExportMonth $month): ClosingCheck
    {
        $drafts = Invoice::query()->withoutGlobalScopes()
            ->where('status', InvoiceStatus::Draft)
            ->where('created_at', '>=', $month->from)->where('created_at', '<', $month->to)
            ->orderBy('id')->pluck('id');

        return new ClosingCheck(
            self::DRAFT_INVOICES,
            'Aucune facture en brouillon dans le mois',
            $drafts->count(),
            $drafts->take(self::SAMPLE)->map(fn (int $id): string => 'Brouillon n° '.$id)->values()->all(),
        );
    }

    private function openCashSessions(ExportMonth $month): ClosingCheck
    {
        $sessions = CashSession::query()->withoutGlobalScopes()->with('agency')
            ->whereNull('closed_at')
            ->whereBetween('business_date', [$month->from->toDateString(), $month->to->subDay()->toDateString()])
            ->orderBy('business_date')->get();

        return new ClosingCheck(
            self::OPEN_CASH_SESSIONS,
            'Toutes les caisses du mois clôturées',
            $sessions->count(),
            $sessions->take(self::SAMPLE)->map(fn (CashSession $session): string => 'Caisse '.$session->agency->name.' du '.$session->business_date->format('d/m/Y'))->values()->all(),
        );
    }

    /**
     * Numéros attribués jusqu'à la fin du mois, par compteur : chaque numéro du mois doit
     * suivre un numéro existant (le premier du compteur excepté).
     */
    private function gaps(ExportMonth $month, Series $series, string $key, string $label): ClosingCheck
    {
        $numbered = Invoice::query()->withoutGlobalScopes()
            ->where('series', $series)->whereNotNull('number')
            ->where('validated_at', '<', $month->to)
            ->get(['number', 'sequence_key', 'validated_at']);
        $missing = [];

        foreach ($numbered->groupBy('sequence_key') as $documents) {
            $sequences = [];

            foreach ($documents as $document) {
                $sequences[self::sequence((string) $document->number)] = $document;
            }

            ksort($sequences);
            $first = array_key_first($sequences);

            foreach ($sequences as $sequence => $document) {
                $inMonth = $document->validated_at !== null && $document->validated_at->greaterThanOrEqualTo($month->from);

                if ($inMonth && $sequence !== $first && ! isset($sequences[$sequence - 1])) {
                    $missing[] = 'Numéro manquant avant '.$document->number;
                }
            }
        }

        return new ClosingCheck($key, $label, count($missing), array_slice($missing, 0, self::SAMPLE));
    }

    private function expensesWithoutMonth(ExportMonth $month): ClosingCheck
    {
        $expenses = Expense::query()->withoutGlobalScopes()
            ->where('status', ExpenseStatus::Recorded)->whereNull('charge_month')
            ->whereBetween('spent_on', [$month->from->toDateString(), $month->to->subDay()->toDateString()])
            ->orderBy('id')->get(['id', 'document_number']);

        return new ClosingCheck(
            self::EXPENSES_WITHOUT_MONTH,
            'Chaque dépense du mois a un mois d\'imputation',
            $expenses->count(),
            $expenses->take(self::SAMPLE)->map(fn (Expense $expense): string => 'Dépense '.($expense->document_number ?? 'n° '.$expense->id))->values()->all(),
        );
    }

    /**
     * Rang dans le compteur : la suite de chiffres finale du numéro (`AVI-000123` → 123).
     */
    private static function sequence(string $number): int
    {
        return preg_match('/(\d+)$/', $number, $match) === 1 ? (int) $match[1] : 0;
    }
}
