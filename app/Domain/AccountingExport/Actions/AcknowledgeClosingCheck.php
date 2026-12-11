<?php

declare(strict_types=1);

namespace App\Domain\AccountingExport\Actions;

use App\Domain\AccountingExport\ClosingChecks;
use App\Domain\AccountingExport\Exceptions\ExportPeriodException;
use App\Domain\AccountingExport\ExportMonth;
use App\Models\ClosingCheckAcknowledgement;
use App\Models\ExportPeriod;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * Case « Vérifié » d'un contrôle « à vérifier » de la clôture mensuelle (E26, D89) :
 * cochée ou décochée par qui peut clôturer, sur une période exportée et non clôturée,
 * seulement pour un contrôle d'appréciation en défaut. Journalisée avec l'auteur
 * (AuditsChanges). Effacée à la réouverture de la période (ReopenPeriod).
 */
final class AcknowledgeClosingCheck
{
    public function __construct(private readonly ClosingChecks $checks) {}

    public function handle(CarbonImmutable|string $month, string $check, bool $verified, User $actor, ?string $note = null): void
    {
        $period = ExportMonth::of($month);
        $label = $period->from->format('m/Y');

        DB::transaction(function () use ($period, $label, $check, $verified, $actor, $note): void {
            $locked = ExportPeriod::query()->lockForUpdate()->where('month', $period->from->toDateString())->first();

            if ($locked === null) {
                throw ExportPeriodException::nothingExported($label);
            }

            if ($locked->isClosed()) {
                throw ExportPeriodException::alreadyClosed($label);
            }

            if (! $actor->can('close', $locked)) {
                throw ExportPeriodException::closeNotAllowed();
            }

            $existing = ClosingCheckAcknowledgement::query()->where('export_period_id', $locked->id)->where('check', $check)->first();

            if (! $verified) {
                $existing?->delete();

                return;
            }

            $target = collect($this->checks->run($period))->first(fn ($candidate): bool => $candidate->key === $check);

            if ($target === null || ! $target->needsReview()) {
                throw ExportPeriodException::nothingToVerify();
            }

            if ($existing === null) {
                ClosingCheckAcknowledgement::query()->create([
                    'export_period_id' => $locked->id,
                    'check' => $check,
                    'acknowledged_by' => $actor->id,
                    'acknowledged_at' => CarbonImmutable::now(),
                    'note' => $note !== null && trim($note) !== '' ? mb_substr(trim($note), 0, 500) : null,
                ]);
            }
        });
    }
}
