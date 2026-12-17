<?php

namespace App\Models;

use App\Enums\SiteOfferStatus;
use App\Support\Audit\AuditsChanges;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;

/**
 * Offre du moment du site public (D124, D129) : du contenu, jamais un prix. Dates incluses.
 * Écrite seulement par App\Domain\Site\Actions ; jamais supprimée (retirée du site).
 *
 * @property int $id
 * @property string $title
 * @property string $text
 * @property string|null $image_path
 * @property CarbonImmutable $starts_on
 * @property CarbonImmutable $ends_on
 * @property bool $is_published
 * @property int $sort_order
 */
#[Fillable(['title', 'text', 'image_path', 'starts_on', 'ends_on', 'is_published', 'sort_order'])]
class SiteOffer extends Model
{
    use AuditsChanges;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'starts_on' => 'immutable_date',
            'ends_on' => 'immutable_date',
            'is_published' => 'boolean',
            'sort_order' => 'integer',
        ];
    }

    public function statusOn(CarbonImmutable $day): SiteOfferStatus
    {
        $date = $day->toDateString();

        return match (true) {
            ! $this->is_published => SiteOfferStatus::Draft,
            $date < $this->starts_on->toDateString() => SiteOfferStatus::Scheduled,
            $date > $this->ends_on->toDateString() => SiteOfferStatus::Ended,
            default => SiteOfferStatus::Live,
        };
    }
}
