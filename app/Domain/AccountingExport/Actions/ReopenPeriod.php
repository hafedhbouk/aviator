<?php

declare(strict_types=1);

namespace App\Domain\AccountingExport\Actions;

use App\Domain\AccountingExport\Exceptions\ExportPeriodException;
use App\Domain\AccountingExport\ExportMonth;
use App\Enums\ExportPeriodStatus;
use App\Models\ClosingCheckAcknowledgement;
use App\Models\ExportPeriod;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * Réouverture exceptionnelle d'une période clôturée (H-06, Q83 par défaut, D73) : super
 * admin seul, motif obligatoire, journalisée (AuditsChanges). La période redevient
 * « exportée » : les écritures du mois sont de nouveau acceptées, et la clôture suivante
 * désigne une nouvelle version de référence des journaux. La correction ordinaire reste un
 * avoir dans la période ouverte.
 */
final class ReopenPeriod
{
    public const MIN_REASON_LENGTH = 10;

    public function handle(CarbonImmutable|string $month, string $reason, User $actor): ExportPeriod
    {
        $period = ExportMonth::of($month);
        $label = $period->from->format('m/Y');
        $reason = trim($reason);

        return DB::transaction(function () use ($period, $label, $reason, $actor): ExportPeriod {
            $locked = ExportPeriod::query()->lockForUpdate()->where('month', $period->from->toDateString())->first();

            if ($locked === null || ! $locked->isClosed()) {
                throw ExportPeriodException::notClosed($label);
            }

            if (! $actor->can('reopen', $locked)) {
                throw ExportPeriodException::reopenNotAllowed();
            }

            if (mb_strlen($reason) < self::MIN_REASON_LENGTH) {
                throw ExportPeriodException::reasonRequired(self::MIN_REASON_LENGTH);
            }

            // Vérifications « À vérifier » effacées : elles seront refaites avant la
            // prochaine clôture (D89). Chaque suppression est journalisée.
            ClosingCheckAcknowledgement::query()->where('export_period_id', $locked->id)->get()->each->delete();

            $locked->forceFill([
                'status' => ExportPeriodStatus::Exported,
                'reopened_at' => CarbonImmutable::now(),
                'reopened_by' => $actor->id,
                'reopen_reason' => mb_substr($reason, 0, 500),
            ])->save();

            return $locked;
        });
    }
}
