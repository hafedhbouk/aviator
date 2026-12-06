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
            $this->gaps($month, Series::Invoice, self::INVOICE_GAPS, 'factures'),
            $this->gaps($month, Series::CreditNote, self::CREDIT_NOTE_GAPS, 'avoirs'),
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

        $sample = $drafts->take(self::SAMPLE)->values();

        return new ClosingCheck(
            self::DRAFT_INVOICES,
            'Aucune facture en brouillon créée dans le mois',
            $drafts->count(),
            $sample->map(fn (int $id): string => 'Brouillon n° '.$id)->all(),
            self::plural($drafts->count(), 'facture en brouillon créée', 'factures en brouillon créées').' dans le mois',
            $sample->all(),
        );
    }

    private function openCashSessions(ExportMonth $month): ClosingCheck
    {
        $sessions = CashSession::query()->withoutGlobalScopes()->with('agency')
            ->whereNull('closed_at')
            ->whereBetween('business_date', [$month->from->toDateString(), $month->to->subDay()->toDateString()])
            ->orderBy('business_date')->get();

        $sample = $sessions->take(self::SAMPLE)->values();

        return new ClosingCheck(
            self::OPEN_CASH_SESSIONS,
            'Toutes les caisses du mois sont clôturées',
            $sessions->count(),
            $sample->map(fn (CashSession $session): string => 'Caisse '.$session->agency->name.' du '.$session->business_date->format('d/m/Y'))->all(),
            self::plural($sessions->count(), 'caisse du mois non clôturée', 'caisses du mois non clôturées'),
            $sample->map(fn (CashSession $session): int => $session->id)->all(),
        );
    }

    /**
     * Numéros attribués jusqu'à la fin du mois, par compteur : chaque numéro du mois doit
     * suivre un numéro existant (le premier du compteur excepté).
     */
    private function gaps(ExportMonth $month, Series $series, string $key, string $documents): ClosingCheck
    {
        $numbered = Invoice::query()->withoutGlobalScopes()
            ->where('series', $series)->whereNotNull('number')
            ->where('validated_at', '<', $month->to)
            ->get(['number', 'sequence_key', 'validated_at']);
        $missing = [];

        foreach ($numbered->groupBy('sequence_key') as $counter) {
            $sequences = [];

            foreach ($counter as $document) {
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

        return new ClosingCheck(
            $key,
            "Numérotation des {$documents} continue, sans trou (RG-07)",
            count($missing),
            array_slice($missing, 0, self::SAMPLE),
            "Numérotation des {$documents} interrompue",
        );
    }

    private function expensesWithoutMonth(ExportMonth $month): ClosingCheck
    {
        $expenses = Expense::query()->withoutGlobalScopes()
            ->where('status', ExpenseStatus::Recorded)->whereNull('charge_month')
            ->whereBetween('spent_on', [$month->from->toDateString(), $month->to->subDay()->toDateString()])
            ->orderBy('id')->get(['id', 'document_number']);

        $sample = $expenses->take(self::SAMPLE)->values();

        return new ClosingCheck(
            self::EXPENSES_WITHOUT_MONTH,
            'Chaque dépense est imputée à un seul mois (RG-17)',
            $expenses->count(),
            $sample->map(fn (Expense $expense): string => 'Dépense '.($expense->document_number ?? 'n° '.$expense->id))->all(),
            self::plural($expenses->count(), 'dépense du mois sans mois d\'imputation', 'dépenses du mois sans mois d\'imputation'),
            $sample->map(fn (Expense $expense): int => $expense->id)->all(),
        );
    }

    private static function plural(int $count, string $one, string $many): string
    {
        return $count.' '.($count > 1 ? $many : $one);
    }

    /**
     * Rang dans le compteur : la suite de chiffres finale du numéro (`AVI-000123` → 123).
     */
    private static function sequence(string $number): int
    {
        return preg_match('/(\d+)$/', $number, $match) === 1 ? (int) $match[1] : 0;
    }
}
