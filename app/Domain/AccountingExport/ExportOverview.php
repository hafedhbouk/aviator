<?php

declare(strict_types=1);

namespace App\Domain\AccountingExport;

use App\Domain\AccountingExport\Actions\GenerateJournal;
use App\Enums\AccountingJournal;
use App\Enums\ExportPeriodStatus;
use App\Enums\InvoiceType;
use App\Models\ExportFile;
use App\Models\ExportPeriod;
use App\Models\Invoice;
use App\Models\Payment;
use App\Support\Money\Money;
use App\Support\Ui\Format;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;

/**
 * Lecture de BO-Exports (H-01 à H-06, D73 à D75) : état de la période, aperçu d'un journal
 * (premières lignes, nombre de lignes, total), fichiers générés et historique des périodes.
 * Aucune écriture ; l'aperçu lit les mêmes lignes que le fichier (Journal::rows).
 */
final class ExportOverview
{
    /** Lignes montrées dans l'aperçu ; le fichier contient tout. */
    public const PREVIEW_ROWS = 8;

    /**
     * Colonnes de l'aperçu (sous-ensemble des colonnes du référentiel) et colonne totalisée.
     *
     * @var array<string, array{columns: list<string>, total: string|null}>
     */
    private const PREVIEW = [
        'sales' => ['columns' => ['Numéro facture', 'Date facture', 'Nom client', 'Matricule fiscal', 'Code fiscal', 'Montant HT', 'Montant TVA', 'Total TTC'], 'total' => 'Montant HT'],
        'credit_notes' => ['columns' => ['Numéro avoir', 'Date', 'Facture initiale', 'Client', 'Montant HT', 'TVA', 'Total'], 'total' => 'Montant HT'],
        'payments' => ['columns' => ['Date encaissement', 'Numéro facture', 'Client', 'Mode de paiement', 'Référence paiement', 'Montant'], 'total' => 'Montant'],
        'deposits' => ['columns' => ['Date opération', 'Référence contrat', 'Client', 'Montant initial', 'Montant restitué', 'Montant retenu', 'Statut'], 'total' => null],
        'expenses' => ['columns' => ['Date dépense', 'Numéro pièce', 'Fournisseur', 'Catégorie', 'Montant HT', 'Montant TVA', 'Montant TTC'], 'total' => 'Montant HT'],
    ];

    /** Exigence du cahier affichée sur l'onglet du journal. */
    private const REQUIREMENTS = [
        'sales' => 'H-01',
        'credit_notes' => 'H-01',
        'payments' => 'H-02',
        'deposits' => 'H-03',
        'expenses' => 'H-04',
    ];

    public static function requirement(AccountingJournal $journal): string
    {
        return self::REQUIREMENTS[$journal->value];
    }

    /**
     * Les trois derniers mois terminés, du plus ancien au plus récent (sélecteur de l'en-tête).
     *
     * @return list<CarbonImmutable>
     */
    public function recentMonths(): array
    {
        $last = CarbonImmutable::now((string) config('app.timezone'))->startOfMonth()->subMonth();

        return [$last->subMonths(2), $last->subMonth(), $last];
    }

    /**
     * Carte « Exports pour l'expert-comptable » du tableau de bord de l'admin du siège
     * (BO-Dashboard-Admin) : dernier mois terminé à exporter, état du mois d'avant, nombre de
     * factures et avoirs validés et d'encaissements du mois (mêmes critères que les journaux).
     *
     * @return array{month: CarbonImmutable, status: ExportPeriodStatus, previous: CarbonImmutable, previous_status: ExportPeriodStatus, documents: int, payments: int}
     */
    public function dashboard(): array
    {
        [, $previous, $last] = $this->recentMonths();
        $month = ExportMonth::of($last);

        return [
            'month' => $last,
            'status' => $this->status($month),
            'previous' => $previous,
            'previous_status' => $this->status(ExportMonth::of($previous)),
            'documents' => Invoice::query()
                ->whereIn('type', [InvoiceType::Invoice->value, InvoiceType::Supplementary->value, InvoiceType::CreditNote->value])
                ->whereNotNull('number')
                ->where('validated_at', '>=', $month->from)->where('validated_at', '<', $month->to)
                ->count(),
            'payments' => Payment::query()->where('status', 'recorded')
                ->where('received_at', '>=', $month->from)->where('received_at', '<', $month->to)
                ->count(),
        ];
    }

    public function period(ExportMonth $month): ?ExportPeriod
    {
        return ExportPeriod::query()->where('month', $month->from->toDateString())->first();
    }

    public function status(ExportMonth $month): ExportPeriodStatus
    {
        return $this->period($month)->status ?? ExportPeriodStatus::Open;
    }

    /**
     * @return array{columns: list<array{label: string, numeric: bool}>, rows: list<list<string>>, count: int, total: Money|null, total_label: string|null}
     */
    public function preview(ExportMonth $month, AccountingJournal $journal, ?int $agencyId): array
    {
        $source = GenerateJournal::source($journal);
        $columns = $source->columns();
        $rows = $source->rows($month, $agencyId);
        usort($rows, JournalRow::compare(...));

        $spec = self::PREVIEW[$journal->value];
        $indexes = array_map(fn (string $name): int => (int) array_search($name, $columns, true), $spec['columns']);
        $totalIndex = $spec['total'] !== null ? array_search($spec['total'], $columns, true) : false;
        $total = $totalIndex === false ? null : Money::zero();
        $numeric = [];

        foreach ($indexes as $position => $index) {
            $numeric[$position] = false;
        }

        foreach ($rows as $row) {
            if ($total !== null && $row->cells[$totalIndex] instanceof Money) {
                $total = $total->plus($row->cells[$totalIndex]);
            }

            foreach ($indexes as $position => $index) {
                $numeric[$position] = $numeric[$position] || $row->cells[$index] instanceof Money;
            }
        }

        return [
            'columns' => array_map(fn (string $label, int $position): array => ['label' => $label, 'numeric' => $numeric[$position]], $spec['columns'], array_keys($spec['columns'])),
            'rows' => array_map(
                fn (JournalRow $row): array => array_map(fn (int $index): string => self::display($row->cells[$index]), $indexes),
                array_slice($rows, 0, self::PREVIEW_ROWS),
            ),
            'count' => count($rows),
            'total' => $total,
            'total_label' => $spec['total'],
        ];
    }

    /**
     * Fichiers générés pour un journal du mois, du plus récent au plus ancien.
     *
     * @return Collection<int, ExportFile>
     */
    public function files(ExportMonth $month, AccountingJournal $journal, ?int $agencyId): Collection
    {
        $period = $this->period($month);

        if ($period === null) {
            return new Collection;
        }

        return $period->files()->with('generatedBy')
            ->where('journal', $journal->value)->where('agency_id', $agencyId)
            ->orderByDesc('generated_at')->orderByDesc('id')->get();
    }

    /**
     * Historique des périodes exportées, de la plus récente à la plus ancienne.
     *
     * @return list<array{month: CarbonImmutable, status: ExportPeriodStatus, journals: int, formats: string, author: string, generated_at: CarbonImmutable|null, closed_at: CarbonImmutable|null, reopened: bool}>
     */
    public function history(int $limit = 12): array
    {
        return ExportPeriod::query()->with(['files.generatedBy'])
            ->orderByDesc('month')->limit($limit)->get()
            ->map(function (ExportPeriod $period): array {
                $files = $period->files->sortByDesc('generated_at');
                $latest = $files->first();
                $formats = $files->map(fn (ExportFile $file): string => $file->format->label())->unique()->sort()->values()->all();

                return [
                    'month' => $period->month,
                    'status' => $period->status,
                    'journals' => $files->map(fn (ExportFile $file): string => $file->journal->value)->unique()->count(),
                    'formats' => implode(', ', $formats),
                    'author' => $latest?->generatedBy->name ?? '—',
                    'generated_at' => $latest?->generated_at,
                    'closed_at' => $period->closed_at,
                    'reopened' => $period->reopened_at !== null,
                ];
            })->values()->all();
    }

    private static function display(mixed $cell): string
    {
        return match (true) {
            $cell === null || $cell === '' => '—',
            $cell instanceof Money => Format::money($cell),
            $cell instanceof CarbonImmutable => Format::date($cell),
            $cell instanceof Percent => $cell->format(',').' %',
            default => (string) $cell,
        };
    }
}
