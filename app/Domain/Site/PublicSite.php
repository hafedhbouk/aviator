<?php

declare(strict_types=1);

namespace App\Domain\Site;

use App\Enums\SitePageKey;
use App\Models\SiteOffer;
use App\Models\SitePage;
use App\Models\SiteTestimonial;
use App\Settings\OnlineSettings;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;

/**
 * Contenus du site public tels que le visiteur les voit : seule lecture admise depuis les
 * pages publiques. Site fermé (online.site_enabled, D126), page non publiée ou offre hors de
 * ses dates : rien. Un brouillon n'en sort jamais.
 */
final readonly class PublicSite
{
    /** Avis affichés au plus sur l'accueil (D134). */
    public const TESTIMONIALS = 6;

    public function __construct(private OnlineSettings $settings) {}

    public function isOpen(): bool
    {
        return $this->settings->site_enabled;
    }

    public function page(SitePageKey $key): ?SiteContent
    {
        if (! $this->isOpen()) {
            return null;
        }

        $published = SitePage::query()->where('key', $key->value)->first()?->published;

        return $published === null ? null : SiteContent::fromArray($published);
    }

    /**
     * Pages en ligne, dans l'ordre du menu : une page non publiée n'y est jamais.
     *
     * @return list<SitePageKey>
     */
    public function publishedPages(): array
    {
        if (! $this->isOpen()) {
            return [];
        }

        $published = SitePage::query()->whereNotNull('published')->get(['id', 'key'])
            ->map(fn (SitePage $page): SitePageKey => $page->key)->all();

        return array_values(array_filter(SitePageKey::cases(), fn (SitePageKey $key): bool => in_array($key, $published, true)));
    }

    /**
     * Offres en ligne ce jour, dans l'ordre choisi.
     *
     * @return list<PublicOffer>
     */
    public function offers(CarbonImmutable $today): array
    {
        if (! $this->isOpen()) {
            return [];
        }

        $date = $today->toDateString();

        return SiteOffer::query()
            ->where('is_published', true)
            ->where('starts_on', '<=', $date)
            ->where('ends_on', '>=', $date)
            ->orderBy('sort_order')->orderBy('ends_on')->orderBy('id')
            ->get()
            ->map(fn (SiteOffer $offer): PublicOffer => PublicOffer::from($offer))
            ->values()
            ->all();
    }

    /**
     * Avis clients publiés (D134), les plus récents d'abord ; aucun si le site est fermé.
     *
     * @return list<PublicTestimonial>
     */
    public function testimonials(): array
    {
        if (! $this->isOpen()) {
            return [];
        }

        return self::testimonialsOf(SiteTestimonial::query()->where('is_published', true));
    }

    /**
     * Aperçu du super admin (D138) : tous les avis, publiés ou non, chacun marqué.
     *
     * @return list<PublicTestimonial>
     */
    public function previewTestimonials(): array
    {
        return self::testimonialsOf(SiteTestimonial::query());
    }

    /**
     * @param  Builder<SiteTestimonial>  $query
     * @return list<PublicTestimonial>
     */
    private static function testimonialsOf(Builder $query): array
    {
        return $query->with('agency')->orderByDesc('reviewed_on')->orderByDesc('id')->limit(self::TESTIMONIALS)->get()
            ->map(fn (SiteTestimonial $testimonial): PublicTestimonial => PublicTestimonial::from($testimonial))
            ->values()->all();
    }
}
