<?php

namespace App\Models;

use App\Enums\IncidentStepKind;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Étape datée du journal d'un sinistre (lot E5, D142), avec une pièce facultative rangée sur
 * le disque privé.
 *
 * @property int $id
 * @property int $incident_id
 * @property IncidentStepKind $kind
 * @property CarbonImmutable $occurred_on
 * @property string|null $note
 * @property string|null $file_path
 * @property int|null $created_by
 * @property CarbonImmutable $created_at
 */
#[Fillable(['incident_id', 'kind', 'occurred_on', 'note', 'file_path', 'created_by'])]
class IncidentStep extends Model
{
    protected function casts(): array
    {
        return [
            'kind' => IncidentStepKind::class,
            'occurred_on' => 'immutable_date',
            'created_at' => 'immutable_datetime',
            'updated_at' => 'immutable_datetime',
        ];
    }

    /**
     * @return BelongsTo<Incident, $this>
     */
    public function incident(): BelongsTo
    {
        return $this->belongsTo(Incident::class);
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function author(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }
}
