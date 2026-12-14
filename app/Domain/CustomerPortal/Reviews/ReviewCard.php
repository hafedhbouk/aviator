<?php

declare(strict_types=1);

namespace App\Domain\CustomerPortal\Reviews;

use Carbon\CarbonImmutable;

/**
 * Location à noter (C-Messages, carte d'avis ; C-Locations, « ★ Donner mon avis ») :
 * « Peugeot 208 · CTR-2027-00209 · du 21 au 26 février ». `publicId` : ULID du contrat.
 */
final readonly class ReviewCard
{
    public function __construct(
        public string $publicId,
        public string $vehicle,
        public string $number,
        public CarbonImmutable $startsAt,
        public CarbonImmutable $endsAt,
    ) {}

    public function summary(): string
    {
        return $this->vehicle.' · '.$this->number.' · '.ReviewRating::period($this->startsAt, $this->endsAt);
    }
}
