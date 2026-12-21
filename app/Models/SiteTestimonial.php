<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\TestimonialSource;
use App\Support\Audit\AuditsChanges;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Avis client du site public (D134, lot R6), saisi par le super admin : prénom et initiale,
 * agence, note, texte, date, origine et date de l'accord du client. Sans lien avec les avis
 * après location (Review, D117), qui ne sont jamais publiés. Écrit par
 * App\Domain\Site\Actions\SaveSiteTestimonial, lu par App\Domain\Site\PublicSite. L'agence ne
 * sert qu'à l'affichage : aucune portée d'agence, l'écran est réservé au super admin.
 *
 * @property int $id
 * @property string $first_name
 * @property string|null $last_initial
 * @property int|null $agency_id
 * @property int|null $rating
 * @property string $text
 * @property CarbonImmutable $reviewed_on
 * @property TestimonialSource $source
 * @property CarbonImmutable|null $consent_on
 * @property string|null $consent_note
 * @property bool $is_published
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 * @property-read Agency|null $agency
 */
#[Fillable(['first_name', 'last_initial', 'agency_id', 'rating', 'text', 'reviewed_on', 'source', 'consent_on', 'consent_note', 'is_published'])]
class SiteTestimonial extends Model
{
    use AuditsChanges;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'rating' => 'integer',
            'reviewed_on' => 'immutable_date',
            'consent_on' => 'immutable_date',
            'source' => TestimonialSource::class,
            'is_published' => 'boolean',
            'created_at' => 'immutable_datetime',
            'updated_at' => 'immutable_datetime',
        ];
    }

    /**
     * @return BelongsTo<Agency, $this>
     */
    public function agency(): BelongsTo
    {
        return $this->belongsTo(Agency::class);
    }
}
