<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\MigrationRunStatus;
use App\Enums\MigrationType;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Lot de reprise des données (phase 10, D95) : un fichier d'un type, sur le disque
 * privé, avec son empreinte SHA-256 et les compteurs de la simulation puis de l'import.
 * Aucune valeur du fichier n'est copiée ici. Écrit uniquement par
 * App\Domain\Migration\Migrator.
 *
 * @property int $id
 * @property MigrationType $type
 * @property string $original_name
 * @property string $file_path
 * @property string $file_sha256
 * @property MigrationRunStatus $status
 * @property int $total_rows
 * @property int $ready_count lignes prêtes (simulation) ou importées
 * @property int $skipped_count lignes déjà présentes, ignorées
 * @property int $rejected_count lignes rejetées
 * @property string|null $report_path
 * @property CarbonImmutable|null $simulated_at
 * @property CarbonImmutable|null $imported_at
 * @property int|null $created_by
 * @property CarbonImmutable $created_at
 */
#[Fillable(['type', 'original_name', 'file_path', 'file_sha256', 'status', 'total_rows', 'ready_count', 'skipped_count',
    'rejected_count', 'report_path', 'simulated_at', 'imported_at', 'created_by'])]
class MigrationRun extends Model
{
    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'type' => MigrationType::class,
            'status' => MigrationRunStatus::class,
            'total_rows' => 'integer',
            'ready_count' => 'integer',
            'skipped_count' => 'integer',
            'rejected_count' => 'integer',
            'simulated_at' => 'immutable_datetime',
            'imported_at' => 'immutable_datetime',
            'created_at' => 'immutable_datetime',
            'updated_at' => 'immutable_datetime',
        ];
    }

    /**
     * @return HasMany<MigrationRow, $this>
     */
    public function rows(): HasMany
    {
        return $this->hasMany(MigrationRow::class);
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }
}
