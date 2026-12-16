<?php

declare(strict_types=1);

namespace App\Domain\Site\Actions;

use App\Domain\Site\SiteContent;
use App\Domain\Site\SiteException;
use App\Domain\Site\SiteImages;
use App\Models\SiteOffer;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;

/**
 * Crée ou modifie une offre du moment (D129), la publie ou la retire du site.
 *
 * - Super admin seulement (SiteOfferPolicy).
 * - Contenu seulement : aucun montant, aucune remise (D124).
 * - Nouvelle offre non publiée. La publication est une action distincte ; l'offre quitte le
 *   site d'elle-même après sa date de fin. Modifier une offre en ligne change le site aussitôt.
 * - Un texte provisoire ne se publie pas, et ne s'enregistre pas sur une offre publiée.
 * - Image contrôlée sur son contenu réel, puis redessinée (S7) ; modifications journalisées (audit).
 */
final readonly class SaveSiteOffer
{
    public function __construct(private SiteImages $images) {}

    /**
     * @param  array<string, mixed>  $data  title, text, image_path, starts_on, ends_on, sort_order
     */
    public function handle(?SiteOffer $offer, array $data, User $actor): SiteOffer
    {
        if (! $actor->can($offer === null ? 'create' : 'update', $offer ?? SiteOffer::class)) {
            throw SiteException::notAllowed();
        }

        $text = fn (string $key): ?string => is_scalar($data[$key] ?? null) ? trim(str_replace("\r\n", "\n", (string) $data[$key])) : null;

        $values = Validator::make([
            'title' => $text('title'),
            'text' => $text('text'),
            'starts_on' => $data['starts_on'] ?? null,
            'ends_on' => $data['ends_on'] ?? null,
            'sort_order' => $data['sort_order'] ?? 0,
        ], [
            'title' => ['required', 'string', 'max:120'],
            'text' => ['required', 'string', 'max:1000'],
            'starts_on' => ['required', 'date_format:Y-m-d'],
            'ends_on' => ['required', 'date_format:Y-m-d', 'after_or_equal:starts_on'],
            'sort_order' => ['nullable', 'integer', 'between:-1000,1000'],
        ], attributes: [
            'title' => 'titre', 'text' => 'texte', 'starts_on' => 'début', 'ends_on' => 'fin', 'sort_order' => 'ordre d\'affichage',
        ])->validate();

        $values['sort_order'] = (int) $values['sort_order'];
        $values['image_path'] = $this->images->accept($data['image_path'] ?? null, 'image_path');

        return DB::transaction(function () use ($offer, $values): SiteOffer {
            $offer = $offer === null ? new SiteOffer(['is_published' => false]) : SiteOffer::query()->lockForUpdate()->findOrFail($offer->id);
            $previous = $offer->image_path;
            $values['image_path'] = $this->images->optimize($values['image_path'], 'image_path');
            $offer->fill($values);

            if ($offer->is_published) {
                self::assertNoPlaceholder($offer);
            }

            $offer->save();
            $this->images->prune($previous === null ? [] : [$previous]);

            return $offer;
        });
    }

    public function setPublished(SiteOffer $offer, bool $published, User $actor): SiteOffer
    {
        if (! $actor->can('update', $offer)) {
            throw SiteException::notAllowed();
        }

        return DB::transaction(function () use ($offer, $published): SiteOffer {
            $offer = SiteOffer::query()->lockForUpdate()->findOrFail($offer->id);

            if ($published) {
                self::assertNoPlaceholder($offer);

                if ($offer->ends_on->toDateString() < CarbonImmutable::today()->toDateString()) {
                    throw SiteException::offerEnded();
                }
            }

            $offer->fill(['is_published' => $published])->save();

            return $offer;
        });
    }

    private static function assertNoPlaceholder(SiteOffer $offer): void
    {
        if (SiteContent::containsPlaceholder($offer->title, $offer->text)) {
            throw SiteException::placeholderLeft("Offre « {$offer->title} » non publiée");
        }
    }
}
