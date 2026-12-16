<?php

declare(strict_types=1);

namespace App\Domain\Site;

use App\Models\SiteOffer;
use Carbon\CarbonImmutable;

/**
 * Offre du moment telle qu'affichée (D129) : contenu seulement, aucun montant (D124).
 */
final readonly class PublicOffer
{
    public function __construct(
        public string $title,
        public string $text,
        public ?string $image,
        public CarbonImmutable $endsOn,
    ) {}

    public static function from(SiteOffer $offer): self
    {
        return new self($offer->title, $offer->text, $offer->image_path, $offer->ends_on);
    }
}
