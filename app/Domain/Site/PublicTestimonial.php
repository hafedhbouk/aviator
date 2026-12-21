<?php

declare(strict_types=1);

namespace App\Domain\Site;

use App\Models\SiteTestimonial;

/**
 * Avis client tel qu'affiché (D134) : prénom et initiale du nom, jamais le nom complet ; ni la
 * date ni la note de l'accord du client.
 */
final readonly class PublicTestimonial
{
    public function __construct(
        public string $name,
        public string $initials,
        public ?int $rating,
        public string $text,
        /** Agence, mois et origine : « Sousse · octobre 2026 · avis après location ». */
        public string $context,
        public bool $published,
    ) {}

    public static function from(SiteTestimonial $testimonial): self
    {
        $initial = $testimonial->last_initial === null ? '' : mb_strtoupper($testimonial->last_initial);
        $name = trim($testimonial->first_name.($initial === '' ? '' : ' '.$initial.'.'));
        $context = array_filter([
            $testimonial->agency?->city,
            $testimonial->reviewed_on->locale('fr')->isoFormat('MMMM YYYY'),
            $testimonial->source->label(),
        ]);

        return new self(
            $name,
            mb_strtoupper(mb_substr($testimonial->first_name, 0, 1)).$initial,
            $testimonial->rating,
            $testimonial->text,
            implode(' · ', $context),
            $testimonial->is_published,
        );
    }
}
