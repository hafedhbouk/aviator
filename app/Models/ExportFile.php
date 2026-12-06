<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\AccountingJournal;
use App\Enums\ExportFormat;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use LogicException;

/**
 * Fichier d'export généré (E20, D74) : un journal, un mois, une agence (ou consolidé),
 * un format, une version. Conservé sur le disque privé avec son empreinte ; jamais
 * modifié ni supprimé.
 *
 * @property int $id
 * @property int $export_period_id
 * @property AccountingJournal $journal
 * @property int|null $agency_id null = consolidé (4 agences)
 * @property ExportFormat $format
 * @property int $version
 * @property string $path
 * @property string $sha256
 * @property int $rows_count
 * @property bool $is_closing_reference
 * @property int|null $generated_by
 * @property CarbonImmutable $generated_at
 * @property-read User|null $generatedBy
 */
#[Fillable(['export_period_id', 'journal', 'agency_id', 'format', 'version', 'path', 'sha256', 'rows_count', 'is_closing_reference', 'generated_by', 'generated_at'])]
class ExportFile extends Model
{
    protected static function booted(): void
    {
        // Fichier conservé tel quel (E20) : seule la marque « version de référence » peut changer.
        static::updating(function (ExportFile $file): void {
            if (array_diff(array_keys($file->getDirty()), ['is_closing_reference', 'updated_at']) !== []) {
                throw new LogicException('Un fichier d\'export ne se modifie pas.');
            }
        });

        static::deleting(function (): void {
            throw new LogicException('Un fichier d\'export ne se supprime pas.');
        });
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'journal' => AccountingJournal::class,
            'format' => ExportFormat::class,
            'version' => 'integer',
            'rows_count' => 'integer',
            'is_closing_reference' => 'boolean',
            'generated_at' => 'immutable_datetime',
        ];
    }

    /**
     * @return BelongsTo<ExportPeriod, $this>
     */
    public function period(): BelongsTo
    {
        return $this->belongsTo(ExportPeriod::class, 'export_period_id');
    }

    /**
     * @return BelongsTo<Agency, $this>
     */
    public function agency(): BelongsTo
    {
        return $this->belongsTo(Agency::class);
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function generatedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'generated_by');
    }
}
