<?php

declare(strict_types=1);

namespace App\Domain\Site;

use App\Enums\SitePageKey;
use App\Models\SiteOffer;
use App\Models\SitePage;
use App\Settings\OnlineSettings;
use Carbon\CarbonImmutable;

/**
 * Contenus du site public tels que le visiteur les voit : seule lecture admise depuis les
 * pages publiques. Site fermé (online.site_enabled, D126), page non publiée ou offre hors de
 * ses dates : rien. Un brouillon n'en sort jamais.
 */
final readonly class PublicSite
{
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
}
