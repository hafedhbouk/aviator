<?php

declare(strict_types=1);

namespace App\Domain\AccountingExport;

use App\Domain\AccountingExport\Journals\SalesJournal;
use App\Enums\ApprovalStatus;
use App\Enums\ApprovalType;
use App\Enums\ClosingCheckLevel;
use App\Enums\ContractStatus;
use App\Enums\ExpenseStatus;
use App\Enums\FiscalValidationStatus;
use App\Enums\InvoiceStatus;
use App\Enums\InvoiceType;
use App\Enums\PaymentStatus;
use App\Models\ApprovalRequest;
use App\Models\CashSession;
use App\Models\ClosingCheckAcknowledgement;
use App\Models\Contract;
use App\Models\Deposit;
use App\Models\Expense;
use App\Models\ExportPeriod;
use App\Models\Invoice;
use App\Models\InvoiceTax;
use App\Models\Payment;
use App\Support\Money\Money;
use App\Support\Sequences\Series;

/**
 * Contrôles de la clôture mensuelle (H-06, D73, E26, D89), sur les 4 agences, rangés selon
 * les 12 points du référentiel fiscal (§11). Lecture seule.
 *
 * - Bloquants (D73, D89) : factures en brouillon, caisses non clôturées, trous de
 *   numérotation des factures et des avoirs, dépense sans mois, TVA collectée du journal
 *   des ventes différente de celle des factures, imputation supérieure au reste dû, code
 *   fiscal CONDITIONAL sans justificatif.
 * - À vérifier (case « Vérifié » journalisée avant la clôture, D89) : impayés, cautions
 *   non restituées, dépenses sans justificatif, écarts de caisse, régularisations en
 *   attente, cohérence contrats / factures / encaissements. Un contrôle d'appréciation ne
 *   bloque pas mécaniquement la clôture.
 * - Sans objet : opérations en devises (D26 : dinar uniquement), affiché sans calcul.
 */
final class ClosingChecks
{
    public const DRAFT_INVOICES = 'draft_invoices';

    public const OPEN_CASH_SESSIONS = 'open_cash_sessions';

    public const INVOICE_GAPS = 'invoice_gaps';

    public const CREDIT_NOTE_GAPS = 'credit_note_gaps';

    public const EXPENSES_WITHOUT_MONTH = 'expenses_without_month';

    public const VAT_MISMATCH = 'vat_mismatch';

    public const OVER_ALLOCATION = 'over_allocation';

    public const CONDITIONAL_WITHOUT_JUSTIFICATION = 'conditional_without_justification';

    public const UNPAID_INVOICES = 'unpaid_invoices';

    public const DEPOSITS_TO_REFUND = 'deposits_to_refund';

    public const EXPENSES_WITHOUT_DOCUMENT = 'expenses_without_document';

    public const CASH_DIFFERENCES = 'cash_differences';

    public const PENDING_REGULARISATIONS = 'pending_regularisations';

    public const CONSISTENCY = 'consistency';

    public const FOREIGN_CURRENCY = 'foreign_currency';

    /** Les 12 points du référentiel fiscal (§11), dans son ordre. */
    public const TOPICS = [
        'invoices' => 'Factures émises',
        'credit_notes' => 'Avoirs',
        'payments' => 'Encaissements',
        'unpaid' => 'Impayés',
        'deposits' => 'Cautions non restituées',
        'expenses' => 'Dépenses',
        'documents' => 'Justificatifs manquants',
        'cash' => 'Écarts de caisse',
        'vat' => 'TVA collectée',
        'currency' => 'Opérations en devises',
        'regularisations' => 'Opérations en attente de régularisation',
        'consistency' => 'Cohérence contrats / factures / paiements',
    ];

    /** Encaissement non imputé signalé au-delà de ce délai (jours, D89). */
    public const UNALLOCATED_PAYMENT_DAYS = 30;

    /** Pièces citées au plus par contrôle. */
    private const SAMPLE = 10;

    /**
     * Tous les contrôles, rangés dans l'ordre des 12 points du référentiel.
     *
     * @return list<ClosingCheck>
     */
    public function run(ExportMonth $month): array
    {
        $checks = [
            $this->draftInvoices($month),
            $this->gaps($month, Series::Invoice, self::INVOICE_GAPS, 'factures', 'invoices'),
            $this->conditionalWithoutJustification($month),
            $this->gaps($month, Series::CreditNote, self::CREDIT_NOTE_GAPS, 'avoirs', 'credit_notes'),
            $this->overAllocation($month),
            $this->unpaidInvoices($month),
            $this->depositsToRefund($month),
            $this->expensesWithoutMonth($month),
            $this->expensesWithoutDocument($month),
            $this->openCashSessions($month),
            $this->cashDifferences($month),
            $this->vatMismatch($month),
            new ClosingCheck(self::FOREIGN_CURRENCY, 'Sans objet : opérations en dinar uniquement (D26)', 0, level: ClosingCheckLevel::NotApplicable, topic: 'currency'),
            $this->pendingRegularisations($month),
            $this->consistency($month),
        ];

        $order = array_flip(array_keys(self::TOPICS));
        usort($checks, fn (ClosingCheck $a, ClosingCheck $b): int => $order[$a->topic] <=> $order[$b->topic]);

        return $checks;
    }

    /**
     * Contrôles bloquants en défaut.
     *
     * @return list<ClosingCheck>
     */
    public function failures(ExportMonth $month): array
    {
        return array_values(array_filter($this->run($month), fn (ClosingCheck $check): bool => $check->blocks()));
    }

    /**
     * Contrôles « à vérifier » en défaut dont la case « Vérifié » n'est pas cochée.
     *
     * @return list<ClosingCheck>
     */
    public function pendingReviews(ExportMonth $month, ?ExportPeriod $period): array
    {
        $acknowledged = $period === null ? [] : self::acknowledgements($period);

        return array_values(array_filter(
            $this->run($month),
            fn (ClosingCheck $check): bool => $check->needsReview() && ! isset($acknowledged[$check->key]),
        ));
    }

    /**
     * Cases « Vérifié » cochées pour la période, par contrôle.
     *
     * @return array<string, ClosingCheckAcknowledgement>
     */
    public static function acknowledgements(ExportPeriod $period): array
    {
        return ClosingCheckAcknowledgement::query()->with('acknowledger')
            ->where('export_period_id', $period->id)->get()->keyBy('check')->all();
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
            topic: 'invoices',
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
            topic: 'cash',
        );
    }

    /**
     * Numéros attribués jusqu'à la fin du mois, par compteur : chaque numéro du mois doit
     * suivre un numéro existant (le premier du compteur excepté).
     */
    private function gaps(ExportMonth $month, Series $series, string $key, string $documents, string $topic): ClosingCheck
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
            topic: $topic,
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
            topic: 'expenses',
        );
    }

    /**
     * TVA collectée : total de la colonne « Montant TVA » du journal des ventes du mois,
     * comparé au total de TVA des factures et factures complémentaires numérotées dans le
     * mois (les factures annulées sont comptées comme dans le journal).
     */
    private function vatMismatch(ExportMonth $month): ClosingCheck
    {
        $journal = app(SalesJournal::class);
        $column = array_search('Montant TVA', $journal->columns(), true);
        $fromJournal = Money::zero();

        foreach ($journal->rows($month, null) as $row) {
            $value = $row->cells[$column] ?? null;
            $fromJournal = $value instanceof Money ? $fromJournal->plus($value) : $fromJournal;
        }

        $zeroCancelled = config('aviator.exports.cancelled_invoice_amounts') === 'zero';
        $fromInvoices = Invoice::query()->withoutGlobalScopes()
            ->whereIn('type', [InvoiceType::Invoice->value, InvoiceType::Supplementary->value])
            ->whereNotNull('number')
            ->where('validated_at', '>=', $month->from)->where('validated_at', '<', $month->to)
            ->when($zeroCancelled, fn ($query) => $query->where('status', '!=', InvoiceStatus::Cancelled->value))
            ->get(['id', 'total_tax_amount'])
            ->reduce(fn (Money $sum, Invoice $invoice): Money => $sum->plus($invoice->total_tax_amount), Money::zero());

        $equal = $fromJournal->equals($fromInvoices);

        return new ClosingCheck(
            self::VAT_MISMATCH,
            'TVA collectée du journal des ventes égale à celle des factures du mois ('.$fromInvoices->format().')',
            $equal ? 0 : 1,
            $equal ? [] : ['journal '.$fromJournal->format().', factures '.$fromInvoices->format()],
            'TVA collectée du journal des ventes différente de celle des factures du mois',
            topic: 'vat',
        );
    }

    /**
     * Imputation supérieure au reste dû : facture numérotée avant la fin du mois dont les
     * encaissements et avoirs imputés dépassent le net à payer, ou encaissement du mois
     * imputé au-delà de son montant.
     */
    private function overAllocation(ExportMonth $month): ClosingCheck
    {
        $invoices = Invoice::query()->withoutGlobalScopes()
            ->whereIn('type', [InvoiceType::Invoice->value, InvoiceType::Supplementary->value])
            ->whereNotNull('number')->where('validated_at', '<', $month->to)
            ->whereColumn('paid_amount', '>', 'total_due_amount')
            ->orderBy('id')->get(['id', 'number']);
        $payments = Payment::query()->withoutGlobalScopes()
            ->where('received_at', '>=', $month->from)->where('received_at', '<', $month->to)
            ->whereColumn('allocated_amount', '>', 'amount')
            ->orderBy('id')->get(['id', 'reference']);

        $items = [
            ...$invoices->map(fn (Invoice $invoice): string => 'Facture '.$invoice->number)->all(),
            ...$payments->map(fn (Payment $payment): string => 'Encaissement '.($payment->reference ?? 'n° '.$payment->id))->all(),
        ];
        $count = count($items);

        return new ClosingCheck(
            self::OVER_ALLOCATION,
            'Aucune imputation supérieure au reste dû',
            $count,
            array_slice($items, 0, self::SAMPLE),
            self::plural($count, 'imputation supérieure au reste dû', 'imputations supérieures au reste dû'),
            topic: 'payments',
        );
    }

    /**
     * Code fiscal CONDITIONAL (référentiel §2) sur une facture numérotée dans le mois, sans
     * justificatif sur les lignes de ce code (D55).
     */
    private function conditionalWithoutJustification(ExportMonth $month): ClosingCheck
    {
        // Filet de sécurité : ValidateInvoice exige déjà ce justificatif ; une facture en
        // défaut ici a été écrite hors du domaine.
        $taxes = InvoiceTax::query()
            ->where('validation_status', FiscalValidationStatus::Conditional->value)
            ->whereHas('invoice', fn ($query) => $query->withoutGlobalScopes()->whereNotNull('number')
                ->where('validated_at', '>=', $month->from)->where('validated_at', '<', $month->to))
            ->with(['invoice' => fn ($query) => $query->withoutGlobalScopes()->with('lines.justifications')])
            ->orderBy('id')->get();

        $missing = $taxes->filter(fn (InvoiceTax $tax): bool => $tax->invoice->lines
            ->where('tax_code_id', $tax->tax_code_id)
            ->every(fn ($line): bool => $line->justifications->isEmpty()))->values();
        $sample = $missing->take(self::SAMPLE);

        return new ClosingCheck(
            self::CONDITIONAL_WITHOUT_JUSTIFICATION,
            'Chaque code fiscal conditionnel a son justificatif',
            $missing->count(),
            $sample->map(fn (InvoiceTax $tax): string => 'Facture '.$tax->invoice->number.' ('.$tax->code.')')->all(),
            self::plural($missing->count(), 'code fiscal conditionnel sans justificatif', 'codes fiscaux conditionnels sans justificatif'),
            $sample->map(fn (InvoiceTax $tax): int => $tax->invoice_id)->all(),
            topic: 'invoices',
        );
    }

    /** Factures du mois non soldées (hors factures annulées ou entièrement créditées). */
    private function unpaidInvoices(ExportMonth $month): ClosingCheck
    {
        $invoices = Invoice::query()->withoutGlobalScopes()
            ->whereIn('type', [InvoiceType::Invoice->value, InvoiceType::Supplementary->value])
            ->whereIn('status', [InvoiceStatus::Validated->value, InvoiceStatus::Issued->value])
            ->where('payment_status', '!=', PaymentStatus::Paid->value)
            ->where('validated_at', '>=', $month->from)->where('validated_at', '<', $month->to)
            ->orderBy('id')->get(['id', 'number', 'total_due_amount', 'paid_amount']);
        $sample = $invoices->take(self::SAMPLE)->values();

        return new ClosingCheck(
            self::UNPAID_INVOICES,
            'Toutes les factures du mois sont soldées',
            $invoices->count(),
            $sample->map(fn (Invoice $invoice): string => $invoice->number.' (reste '.$invoice->total_due_amount->minus($invoice->paid_amount)->format().')')->all(),
            self::plural($invoices->count(), 'facture du mois non soldée', 'factures du mois non soldées'),
            $sample->map(fn (Invoice $invoice): int => $invoice->id)->all(),
            ClosingCheckLevel::Review,
            'unpaid',
        );
    }

    /** Cautions encore détenues pour des contrats restitués avant la fin du mois. */
    private function depositsToRefund(ExportMonth $month): ClosingCheck
    {
        $deposits = Deposit::query()->withoutGlobalScopes()
            ->whereHas('contract', fn ($query) => $query->withoutGlobalScopes()
                ->whereIn('status', [ContractStatus::Returned->value, ContractStatus::Closed->value])
                ->where('returned_at', '<', $month->to))
            ->orderBy('id')->get();
        $open = $deposits->filter(fn (Deposit $deposit): bool => $deposit->remaining()->isPositive())->values();
        $sample = $open->take(self::SAMPLE);

        return new ClosingCheck(
            self::DEPOSITS_TO_REFUND,
            'Aucune caution détenue pour un contrat restitué',
            $open->count(),
            $sample->map(fn (Deposit $deposit): string => 'Reçu '.$deposit->receipt_number)->all(),
            self::plural($open->count(), 'caution non restituée d\'un contrat restitué', 'cautions non restituées de contrats restitués'),
            $sample->map(fn (Deposit $deposit): int => $deposit->id)->all(),
            ClosingCheckLevel::Review,
            'deposits',
        );
    }

    private function expensesWithoutDocument(ExportMonth $month): ClosingCheck
    {
        $expenses = Expense::query()->withoutGlobalScopes()
            ->where('status', ExpenseStatus::Recorded)->whereNull('file_path')
            ->where('charge_month', $month->from->toDateString())
            ->orderBy('id')->get(['id', 'document_number']);
        $sample = $expenses->take(self::SAMPLE)->values();

        return new ClosingCheck(
            self::EXPENSES_WITHOUT_DOCUMENT,
            'Chaque dépense du mois a son justificatif',
            $expenses->count(),
            $sample->map(fn (Expense $expense): string => 'Dépense '.($expense->document_number ?? 'n° '.$expense->id))->all(),
            self::plural($expenses->count(), 'dépense du mois sans justificatif', 'dépenses du mois sans justificatif'),
            $sample->map(fn (Expense $expense): int => $expense->id)->all(),
            ClosingCheckLevel::Review,
            'documents',
        );
    }

    private function cashDifferences(ExportMonth $month): ClosingCheck
    {
        $sessions = CashSession::query()->withoutGlobalScopes()->with('agency')
            ->whereNotNull('closed_at')
            ->whereBetween('business_date', [$month->from->toDateString(), $month->to->subDay()->toDateString()])
            ->orderBy('business_date')->get()
            ->filter(fn (CashSession $session): bool => $session->difference_amount !== null && ! $session->difference_amount->isZero())
            ->values();
        $sample = $sessions->take(self::SAMPLE);

        return new ClosingCheck(
            self::CASH_DIFFERENCES,
            'Aucun écart de caisse dans le mois',
            $sessions->count(),
            $sample->map(fn (CashSession $session): string => 'Caisse '.$session->agency->name.' du '.$session->business_date->format('d/m/Y').' ('.$session->difference_amount?->format().')')->all(),
            self::plural($sessions->count(), 'écart de caisse', 'écarts de caisse'),
            $sample->map(fn (CashSession $session): int => $session->id)->all(),
            ClosingCheckLevel::Review,
            'cash',
        );
    }

    /**
     * Régularisations en attente à la fin du mois : retenues sur caution en attente
     * d'approbation, avoirs et factures complémentaires restés en brouillon depuis un mois
     * antérieur (ceux du mois relèvent du contrôle bloquant des brouillons).
     */
    private function pendingRegularisations(ExportMonth $month): ClosingCheck
    {
        $retentions = ApprovalRequest::query()->withoutGlobalScopes()
            ->where('type', ApprovalType::Retention->value)->where('status', ApprovalStatus::Pending->value)
            ->where('created_at', '<', $month->to)->orderBy('id')->pluck('id');
        $drafts = Invoice::query()->withoutGlobalScopes()
            ->whereIn('type', [InvoiceType::CreditNote->value, InvoiceType::Supplementary->value])
            ->where('status', InvoiceStatus::Draft)->where('created_at', '<', $month->from)
            ->orderBy('id')->get(['id', 'type']);

        $items = [
            ...$retentions->map(fn (int $id): string => 'Retenue en attente d\'approbation n° '.$id)->all(),
            ...$drafts->map(fn (Invoice $invoice): string => $invoice->type->label().' en brouillon n° '.$invoice->id)->all(),
        ];
        $count = count($items);

        return new ClosingCheck(
            self::PENDING_REGULARISATIONS,
            'Aucune régularisation en attente',
            $count,
            array_slice($items, 0, self::SAMPLE),
            self::plural($count, 'régularisation en attente', 'régularisations en attente'),
            level: ClosingCheckLevel::Review,
            topic: 'regularisations',
        );
    }

    /**
     * Cohérence contrats / factures / encaissements : contrat restitué dans le mois sans
     * facture, facture du mois d'un contrat annulé, encaissement non entièrement imputé reçu
     * plus de 30 jours avant la fin du mois.
     */
    private function consistency(ExportMonth $month): ClosingCheck
    {
        $returned = Contract::query()->withoutGlobalScopes()
            ->whereIn('status', [ContractStatus::Returned->value, ContractStatus::Closed->value])
            ->where('returned_at', '>=', $month->from)->where('returned_at', '<', $month->to)
            ->orderBy('id')->pluck('number', 'id');
        $billed = Invoice::query()->withoutGlobalScopes()
            ->whereIn('type', [InvoiceType::Invoice->value, InvoiceType::Supplementary->value])
            ->where('status', '!=', InvoiceStatus::Cancelled->value)
            ->whereIn('contract_id', $returned->keys()->all())
            ->pluck('contract_id')->unique()->all();
        $unbilled = $returned->except($billed)->values();
        $cancelledContracts = Invoice::query()->withoutGlobalScopes()
            ->whereIn('type', [InvoiceType::Invoice->value, InvoiceType::Supplementary->value])
            ->whereIn('status', [InvoiceStatus::Validated->value, InvoiceStatus::Issued->value])
            ->where('validated_at', '>=', $month->from)->where('validated_at', '<', $month->to)
            ->whereHas('contract', fn ($query) => $query->withoutGlobalScopes()->where('status', ContractStatus::Cancelled->value))
            ->orderBy('id')->pluck('number');
        $unallocated = Payment::query()->withoutGlobalScopes()
            ->where('status', 'recorded')
            ->where('received_at', '<', $month->to->subDays(self::UNALLOCATED_PAYMENT_DAYS))
            ->whereColumn('allocated_amount', '<', 'amount')
            ->orderBy('id')->get(['id', 'reference']);

        $items = [
            ...$unbilled->map(fn (string $number): string => 'Contrat '.$number.' restitué sans facture')->all(),
            ...$cancelledContracts->map(fn (?string $number): string => 'Facture '.$number.' d\'un contrat annulé')->all(),
            ...$unallocated->map(fn (Payment $payment): string => 'Encaissement '.($payment->reference ?? 'n° '.$payment->id).' non imputé depuis plus de '.self::UNALLOCATED_PAYMENT_DAYS.' jours')->all(),
        ];
        $count = count($items);

        return new ClosingCheck(
            self::CONSISTENCY,
            'Contrats, factures et encaissements cohérents',
            $count,
            array_slice($items, 0, self::SAMPLE),
            self::plural($count, 'incohérence entre contrats, factures et encaissements', 'incohérences entre contrats, factures et encaissements'),
            level: ClosingCheckLevel::Review,
            topic: 'consistency',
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
