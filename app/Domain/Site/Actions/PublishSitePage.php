<?php

declare(strict_types=1);

namespace App\Domain\Site\Actions;

use App\Domain\Site\SiteContent;
use App\Domain\Site\SiteException;
use App\Domain\Site\SiteImages;
use App\Models\SitePage;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * Publie le brouillon d'une page du site public, ou la retire du site (D127).
 *
 * - Super admin seulement (SitePagePolicy).
 * - Une page sans bloc, ou qui contient encore un texte provisoire (Q119), ne se publie pas.
 * - Une page retirée garde son brouillon. Publication et retrait journalisés (audit).
 */
final readonly class PublishSitePage
{
    public function __construct(private SiteImages $images) {}

    public function publish(SitePage $page, User $actor): SitePage
    {
        return $this->write($page, $actor, function (SitePage $page) use ($actor): array {
            $content = SiteContent::fromArray($page->draft);

            if ($content->blocks === []) {
                throw SiteException::emptyPage($page->key);
            }

            if ($content->hasPlaceholder()) {
                throw SiteException::placeholderLeft("Page « {$page->key->label()} » non publiée");
            }

            return ['published' => $content->toArray(), 'published_at' => CarbonImmutable::now(), 'published_by' => $actor->id];
        });
    }

    public function withdraw(SitePage $page, User $actor): SitePage
    {
        return $this->write($page, $actor, fn (): array => ['published' => null, 'published_at' => null, 'published_by' => null]);
    }

    /**
     * @param  callable(SitePage): array<string, mixed>  $values
     */
    private function write(SitePage $page, User $actor, callable $values): SitePage
    {
        if (! $actor->can('update', $page)) {
            throw SiteException::notAllowed();
        }

        return DB::transaction(function () use ($page, $values): SitePage {
            $page = SitePage::query()->lockForUpdate()->findOrFail($page->id);
            $previous = SiteContent::fromArray($page->published ?? [])->images();
            $page->fill($values($page))->save();
            $this->images->prune($previous);

            return $page;
        });
    }
}
