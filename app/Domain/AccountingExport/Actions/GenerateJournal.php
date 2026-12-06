<?php

declare(strict_types=1);

namespace App\Domain\AccountingExport\Actions;

use App\Domain\AccountingExport\ExportMonth;
use App\Domain\AccountingExport\Journals\CreditNotesJournal;
use App\Domain\AccountingExport\Journals\DepositsJournal;
use App\Domain\AccountingExport\Journals\ExpensesJournal;
use App\Domain\AccountingExport\Journals\Journal;
use App\Domain\AccountingExport\Journals\PaymentsJournal;
use App\Domain\AccountingExport\Journals\SalesJournal;
use App\Domain\AccountingExport\JournalWriter;
use App\Enums\AccountingJournal;
use App\Enums\ExportFormat;
use App\Enums\ExportPeriodStatus;
use App\Models\Agency;
use App\Models\ExportFile;
use App\Models\ExportPeriod;
use App\Models\User;
use App\Support\Authorization\Permission;
use App\Support\Files\PrivateFiles;
use Carbon\CarbonImmutable;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use InvalidArgumentException;

/**
 * Génère un journal comptable d'un mois (H-01 à H-05, D71 à D75) pour une agence ou
 * consolidé, en XLSX ou en CSV, et le conserve sur le disque privé avec son empreinte
 * SHA-256, son nombre de lignes et son auteur (`export_files`). Les fichiers sont versionnés :
 * une régénération au contenu identique (même SHA-256) rend la version existante, sans en
 * créer de nouvelle (E20) ; un contenu changé crée la version suivante. La période passe de
 * « ouverte » à « exportée » au premier journal. Admin et super admin (exports.accounting).
 */
final class GenerateJournal
{
    /** Nom du journal dans les fichiers : `aviator_ventes_2026-11_djerba_v1`. */
    private const FILE_NAMES = [
        'sales' => 'ventes',
        'credit_notes' => 'avoirs',
        'payments' => 'encaissements',
        'deposits' => 'cautions',
        'expenses' => 'depenses',
    ];

    public function __construct(private readonly JournalWriter $writer) {}

    public static function source(AccountingJournal $journal): Journal
    {
        return match ($journal) {
            AccountingJournal::Sales => app(SalesJournal::class),
            AccountingJournal::CreditNotes => app(CreditNotesJournal::class),
            AccountingJournal::Payments => app(PaymentsJournal::class),
            AccountingJournal::Deposits => app(DepositsJournal::class),
            AccountingJournal::Expenses => app(ExpensesJournal::class),
        };
    }

    /**
     * Nom du fichier, sans extension (D72) : `aviator_ventes_2026-11_djerba_v1`.
     */
    public static function fileName(AccountingJournal $journal, ExportMonth $month, ?Agency $agency, int $version): string
    {
        return implode('_', ['aviator', self::FILE_NAMES[$journal->value], $month->key(), $agency !== null ? Str::slug($agency->name) : 'consolide', 'v'.$version]);
    }

    /**
     * @throws AuthorizationException
     */
    public function handle(CarbonImmutable|string $month, AccountingJournal $journal, ?int $agencyId, ExportFormat $format, User $actor): ExportFile
    {
        if (! $actor->can(Permission::ExportsAccounting->value)) {
            throw new AuthorizationException('Exports comptables réservés au siège.');
        }

        $period = ExportMonth::of($month);
        $agency = $agencyId !== null ? Agency::query()->findOrFail($agencyId) : null;

        if ($period->from->greaterThan(CarbonImmutable::now((string) config('app.timezone'))->startOfMonth())) {
            throw new InvalidArgumentException('Un mois à venir ne s\'exporte pas.');
        }

        $source = self::source($journal);
        $rows = $source->rows($period, $agencyId);
        $bytes = $this->writer->render($source->columns(), $rows, $format, $period);
        $sha256 = hash('sha256', $bytes);

        return DB::transaction(function () use ($period, $journal, $agency, $format, $actor, $bytes, $sha256, $rows): ExportFile {
            // Deux premiers exports simultanés du mois : createOrFirst absorbe le doublon sur
            // la clé unique, puis la période est relue sous verrou.
            ExportPeriod::query()->createOrFirst(['month' => $period->from->toDateString()], ['status' => ExportPeriodStatus::Open]);
            $exportPeriod = ExportPeriod::query()->lockForUpdate()->where('month', $period->from->toDateString())->firstOrFail();

            $latest = $exportPeriod->files()
                ->where('journal', $journal->value)->where('format', $format->value)
                ->where('agency_id', $agency?->id)
                ->orderByDesc('version')->first();

            if ($latest !== null && $latest->sha256 === $sha256) {
                return $latest;
            }

            $version = ($latest->version ?? 0) + 1;
            $path = 'exports/'.$period->key().'/'.self::fileName($journal, $period, $agency, $version).'.'.$format->value;

            Storage::disk(PrivateFiles::DISK)->put($path, $bytes);

            if ($exportPeriod->status === ExportPeriodStatus::Open) {
                $exportPeriod->forceFill(['status' => ExportPeriodStatus::Exported])->save();
            }

            return ExportFile::query()->create([
                'export_period_id' => $exportPeriod->id,
                'journal' => $journal,
                'agency_id' => $agency?->id,
                'format' => $format,
                'version' => $version,
                'path' => $path,
                'sha256' => $sha256,
                'rows_count' => count($rows),
                'is_closing_reference' => false,
                'generated_by' => $actor->id,
                'generated_at' => CarbonImmutable::now(),
            ]);
        });
    }
}
