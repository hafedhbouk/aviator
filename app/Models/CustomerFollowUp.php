<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\CustomerSegment;
use App\Support\Audit\AuditsChanges;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Rappel de suivi (K-17) : pour un client ou pour un segment (D64), assigné à un
 * utilisateur, à faire avant une date, coché une fois fait. Pas d'agence : lu par son
 * responsable, son auteur et le super admin (CustomerFollowUpPolicy). Texte du rappel
 * jamais copié dans le journal d'audit (RG-20). Écrit uniquement par
 * App\Domain\Crm\Actions\ScheduleFollowUp et FollowUpBoard::toggle.
 *
 * @property int $id
 * @property int|null $customer_id
 * @property CustomerSegment|null $segment
 * @property int $assigned_to
 * @property CarbonImmutable $due_on
 * @property CarbonImmutable|null $done_at
 * @property int|null $done_by
 * @property string|null $note
 * @property int|null $created_by
 */
#[Fillable(['customer_id', 'segment', 'assigned_to', 'due_on', 'done_at', 'done_by', 'note', 'created_by'])]
class CustomerFollowUp extends Model
{
    use AuditsChanges;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'segment' => CustomerSegment::class,
            'due_on' => 'immutable_date',
            'done_at' => 'immutable_datetime',
            'created_at' => 'immutable_datetime',
            'updated_at' => 'immutable_datetime',
        ];
    }

    /**
     * Texte libre jamais recopié dans le journal d'audit (RG-20).
     *
     * @return list<string>
     */
    public function sensitiveAuditAttributes(): array
    {
        return ['note'];
    }

    public function isDone(): bool
    {
        return $this->done_at !== null;
    }

    public function isOverdue(): bool
    {
        return ! $this->isDone() && $this->due_on->lt(CarbonImmutable::today());
    }

    /**
     * @return BelongsTo<Customer, $this>
     */
    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class);
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function assignee(): BelongsTo
    {
        return $this->belongsTo(User::class, 'assigned_to');
    }
}
