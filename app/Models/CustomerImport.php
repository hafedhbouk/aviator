<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\CustomerImportStatus;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Import de clients existants (K-06, D63) : fichier sur le disque privé, empreinte
 * SHA-256, compteurs de la simulation puis de l'import. Aucune valeur du fichier n'est
 * copiée ici. Écrit uniquement par App\Domain\Crm\Import\CustomerImporter.
 *
 * @property int $id
 * @property string $original_name
 * @property string $file_path
 * @property string $file_sha256
 * @property CustomerImportStatus $status
 * @property int $total_rows
 * @property int $imported_count clients créés, « à compléter » compris
 * @property int $duplicate_count
 * @property int $anomaly_count lignes rejetées
 * @property int $incomplete_count clients créés sans pièce ni permis
 * @property string|null $report_path
 * @property CarbonImmutable|null $simulated_at
 * @property CarbonImmutable|null $imported_at
 * @property int|null $created_by
 * @property CarbonImmutable $created_at
 */
#[Fillable(['original_name', 'file_path', 'file_sha256', 'status', 'total_rows', 'imported_count', 'duplicate_count',
    'anomaly_count', 'incomplete_count', 'report_path', 'simulated_at', 'imported_at', 'created_by'])]
class CustomerImport extends Model
{
    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'status' => CustomerImportStatus::class,
            'total_rows' => 'integer',
            'imported_count' => 'integer',
            'duplicate_count' => 'integer',
            'anomaly_count' => 'integer',
            'incomplete_count' => 'integer',
            'simulated_at' => 'immutable_datetime',
            'imported_at' => 'immutable_datetime',
            'created_at' => 'immutable_datetime',
            'updated_at' => 'immutable_datetime',
        ];
    }

    /** Clients complets, prêts à louer (« prêts à importer »). */
    public function readyCount(): int
    {
        return $this->imported_count - $this->incomplete_count;
    }

    /**
     * @return HasMany<CustomerImportRow, $this>
     */
    public function rows(): HasMany
    {
        return $this->hasMany(CustomerImportRow::class);
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }
}
