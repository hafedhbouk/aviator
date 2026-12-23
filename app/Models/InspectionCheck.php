<?php

namespace App\Models;

use App\Enums\MechanicalCheckResult;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Point de la check-list mécanique d'un état des lieux de retour (lot E3b).
 *
 * @property int $id
 * @property int $inspection_id
 * @property string $point
 * @property MechanicalCheckResult $result
 * @property string|null $note
 * @property int|null $created_by
 * @property CarbonImmutable $created_at
 */
#[Fillable(['inspection_id', 'point', 'result', 'note', 'created_by'])]
class InspectionCheck extends Model
{
    protected function casts(): array
    {
        return [
            'result' => MechanicalCheckResult::class,
            'created_at' => 'immutable_datetime',
            'updated_at' => 'immutable_datetime',
        ];
    }

    /**
     * @return BelongsTo<Inspection, $this>
     */
    public function inspection(): BelongsTo
    {
        return $this->belongsTo(Inspection::class);
    }
}
