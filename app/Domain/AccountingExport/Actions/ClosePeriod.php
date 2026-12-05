<?php

declare(strict_types=1);

namespace App\Domain\AccountingExport\Actions;

use App\Domain\AccountingExport\ClosingChecks;
use App\Domain\AccountingExport\Exceptions\ExportPeriodException;
use App\Domain\AccountingExport\ExportMonth;
use App\Enums\ExportPeriodStatus;
use App\Models\ExportFile;
use App\Models\ExportPeriod;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * Clôture d'une période exportée (H-06, RG-12, D73) : mois terminé, au moins un journal
 * généré, case de confirmation cochée, tous les contrôles avant clôture réussis. La
 * clôture fige les journaux générés à cet instant : la dernière version de chaque journal
 * (par agence et par format) devient la version de référence. Dès lors, ClosedPeriodGuard
 * refuse toute écriture datée du mois. Journalisée (AuditsChanges). Admin et super admin.
 */
final class ClosePeriod
{
    public function __construct(private readonly ClosingChecks $checks) {}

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
     * Version de référence : la dernière de chaque journal, agence et format ; les
     * références d'une clôture précédente (avant réouverture) cèdent la place.
     */
    private function markReferences(ExportPeriod $period): void
    {
        foreach ($period->files()->where('is_closing_reference', true)->get() as $file) {
            $file->forceFill(['is_closing_reference' => false])->save();
        }

        $latest = [];

        foreach ($period->files()->orderBy('version')->get() as $file) {
            $latest[$file->journal->value.'|'.$file->agency_id.'|'.$file->format->value] = $file;
        }

        foreach ($latest as $file) {
            /** @var ExportFile $file */
            $file->forceFill(['is_closing_reference' => true])->save();
        }
    }
}
