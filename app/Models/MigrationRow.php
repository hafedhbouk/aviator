<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\MigrationRowOutcome;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphTo;

/**
 * Ligne traitée d'un lot de reprise (D95). `imported_key` (type et référence d'origine)
 * n'est rempli que pour une ligne importée, sous un index unique : un même objet ne peut
 * pas être importé deux fois. Le message ne recopie aucune valeur fautive.
 *
 * @property int $id
 * @property int $migration_run_id
 * @property int $row_number
 * @property string|null $legacy_reference
 * @property string|null $imported_key
 * @property MigrationRowOutcome $outcome
 * @property string|null $message
 * @property string|null $subject_type
 * @property int|null $subject_id
 * @property CarbonImmutable $created_at
 */
#[Fillable(['migration_run_id', 'row_number', 'legacy_reference', 'imported_key', 'outcome', 'message', 'subject_type', 'subject_id'])]
class MigrationRow extends Model
{
    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'outcome' => MigrationRowOutcome::class,
            'row_number' => 'integer',
            'subject_id' => 'integer',
            'created_at' => 'immutable_datetime',
            'updated_at' => 'immutable_datetime',
        ];
    }

    /**
     * @return BelongsTo<MigrationRun, $this>
     */
    public function run(): BelongsTo
    {
        return $this->belongsTo(MigrationRun::class, 'migration_run_id');
    }

    /**
     * @return MorphTo<Model, $this>
     */
    public function subject(): MorphTo
    {
        return $this->morphTo();
    }
}
