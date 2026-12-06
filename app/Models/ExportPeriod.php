<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\ExportPeriodStatus;
use App\Support\Audit\AuditsChanges;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Période d'export (H-06, RG-12, D73) : un mois civil, à l'heure de Tunis. Close, elle
 * bloque toute écriture datée de son mois (ClosedPeriodGuard) ; seul le super admin la
 * rouvre, avec un motif. Commune aux 4 agences ; écrite uniquement par
 * App\Domain\AccountingExport.
 *
 * @property int $id
 * @property CarbonImmutable $month premier jour du mois
 * @property ExportPeriodStatus $status
 * @property CarbonImmutable|null $closed_at
 * @property int|null $closed_by
 * @property CarbonImmutable|null $reopened_at
 * @property int|null $reopened_by
 * @property string|null $reopen_reason
 * @property-read User|null $closedBy
 * @property-read User|null $reopenedBy
 */
#[Fillable(['month', 'status', 'closed_at', 'closed_by', 'reopened_at', 'reopened_by', 'reopen_reason'])]
class ExportPeriod extends Model
{
    use AuditsChanges;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'month' => 'immutable_date',
            'status' => ExportPeriodStatus::class,
            'closed_at' => 'immutable_datetime',
            'reopened_at' => 'immutable_datetime',
        ];
    }

    public function isClosed(): bool
    {
        return $this->status === ExportPeriodStatus::Closed;
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function closedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'closed_by');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function reopenedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reopened_by');
    }

    /**
     * @return HasMany<ExportFile, $this>
     */
    public function files(): HasMany
    {
        return $this->hasMany(ExportFile::class);
    }
}
