<?php

namespace App\Models;

use App\Enums\SitePageKey;
use App\Enums\SitePageStatus;
use App\Support\Audit\AuditsChanges;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Page du site public (D127) : brouillon et version publiée, deux copies complètes.
 * Écrite seulement par App\Domain\Site\Actions ; lue par le public par App\Domain\Site\PublicSite.
 * Les cinq lignes viennent de la migration : aucune création, aucune suppression.
 *
 * @property int $id
 * @property SitePageKey $key
 * @property array<string, mixed> $draft
 * @property array<string, mixed>|null $published
 * @property CarbonImmutable|null $published_at
 * @property int|null $published_by
 * @property CarbonImmutable|null $updated_at
 */
#[Fillable(['draft', 'published', 'published_at', 'published_by'])]
class SitePage extends Model
{
    use AuditsChanges;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'key' => SitePageKey::class,
            'draft' => 'array',
            'published' => 'array',
            'published_at' => 'immutable_datetime',
            'updated_at' => 'immutable_datetime',
        ];
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function publisher(): BelongsTo
    {
        return $this->belongsTo(User::class, 'published_by');
    }

    public function status(): SitePageStatus
    {
        return match (true) {
            $this->published === null => SitePageStatus::Draft,
            $this->published == $this->draft => SitePageStatus::Published,
            default => SitePageStatus::Changed,
        };
    }
}
