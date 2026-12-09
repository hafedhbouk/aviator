<?php

declare(strict_types=1);

namespace App\Domain\AccountingExport\Actions;

use App\Domain\AccountingExport\ClosingChecks;
use App\Domain\AccountingExport\Exceptions\ExportPeriodException;
use App\Domain\AccountingExport\ExportMonth;
use App\Domain\AccountingExport\JournalWriter;
use App\Enums\ExportPeriodStatus;
use App\Models\ExportFile;
use App\Models\ExportPeriod;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * Clôture d'une période exportée (H-06, RG-12, D73, E26, D89) : mois terminé, au moins un
 * journal généré, case de confirmation cochée, aucun contrôle bloquant en défaut, chaque
 * contrôle « à vérifier » en défaut coché « Vérifié ». La
 * clôture fige les journaux générés à cet instant : la dernière version de chaque journal
 * (par agence et par format) devient la version de référence, à condition d'être encore à
 * jour : un journal dont les données ont changé depuis sa génération bloque la clôture. Dès lors, ClosedPeriodGuard
 * refuse toute écriture datée du mois. Journalisée (AuditsChanges). Admin et super admin.
 */
final class ClosePeriod
{
    public function __construct(
        private readonly ClosingChecks $checks,
        private readonly JournalWriter $writer,
    ) {}

    public function handle(CarbonImmutable|string $month, bool $confirmed, User $actor): ExportPeriod
    {
        $period = ExportMonth::of($month);
        $label = $period->from->format('m/Y');

        if ($period->to->greaterThan(CarbonImmutable::now((string) config('app.timezone')))) {
            throw ExportPeriodException::monthNotEnded($label);
        }

        return DB::transaction(function () use ($period, $label, $confirmed, $actor): ExportPeriod {
            $locked = ExportPeriod::query()->lockForUpdate()->where('month', $period->from->toDateString())->first();

            if ($locked === null || $locked->status === ExportPeriodStatus::Open) {
                throw ExportPeriodException::nothingExported($label);
            }

            if ($locked->isClosed()) {
                throw ExportPeriodException::alreadyClosed($label);
            }

            if (! $actor->can('close', $locked)) {
                throw ExportPeriodException::closeNotAllowed();
            }

            if (! $confirmed) {
                throw ExportPeriodException::confirmationRequired();
            }

            $failures = $this->checks->failures($period);

            if ($failures !== []) {
                throw ExportPeriodException::checksFailed($failures);
            }

            $reviews = $this->checks->pendingReviews($period, $locked);

            if ($reviews !== []) {
                throw ExportPeriodException::reviewsPending($reviews);
            }

            $stale = $this->staleFiles($locked, $period);

            if ($stale !== []) {
                throw ExportPeriodException::staleJournals($stale);
            }

            $this->markReferences($locked);

            $locked->forceFill([
                'status' => ExportPeriodStatus::Closed,
                'closed_at' => CarbonImmutable::now(),
                'closed_by' => $actor->id,
            ])->save();

            return $locked;
        });
    }

    /**
     * Dernière version de chaque journal, agence et format.
     *
     * @return array<string, ExportFile>
     */
    private function latestFiles(ExportPeriod $period): array
    {
        $latest = [];

        foreach ($period->files()->orderBy('version')->get() as $file) {
            $latest[$file->journal->value.'|'.$file->agency_id.'|'.$file->format->value] = $file;
        }

        return $latest;
    }

    /**
     * Journaux dont le contenu ne correspond plus aux données du mois (écriture postérieure
     * à la génération, réglage d'export modifié) : le fichier figé à la clôture doit être
     * celui que produirait le mois clôturé. Le journal est recalculé et son SHA-256 comparé.
     *
     * @return list<string> noms des fichiers périmés
     */
    private function staleFiles(ExportPeriod $period, ExportMonth $month): array
    {
        $stale = [];

        foreach ($this->latestFiles($period) as $file) {
            $source = GenerateJournal::source($file->journal);
            $bytes = $this->writer->render($source->columns(), $source->rows($month, $file->agency_id), $file->format, $month);

            if (! hash_equals($file->sha256, hash('sha256', $bytes))) {
                $stale[] = basename($file->path);
            }
        }

        return $stale;
    }

    /**
     * Version de référence : la dernière de chaque journal, agence et format ; les
     * références d'une clôture précédente (avant réouverture) cèdent la place.
     */
    private function markReferences(ExportPeriod $period): void
    {
        foreach ($period->files()->where('is_closing_reference', true)->get() as $file) {
            $file->forceFill(['is_closing_reference' => false])->save();
        }

        foreach ($this->latestFiles($period) as $file) {
            $file->forceFill(['is_closing_reference' => true])->save();
        }
    }
}
