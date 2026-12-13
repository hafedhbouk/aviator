<?php

declare(strict_types=1);

namespace App\Domain\CustomerPortal\Rentals;

use Carbon\CarbonImmutable;

/**
 * Panneau « Prolonger ma location » (C-Locations, L-15).
 */
final readonly class ExtensionForm
{
    /**
     * @param  list<ExtensionChoice>  $choices
     */
    public function __construct(
        public string $publicId,
        public string $number,
        public string $vehicle,
        public CarbonImmutable $currentEndsAt,
        public array $choices,
        public ?CarbonImmutable $pendingEndsAt,
    ) {}

    public function choice(?string $value): ?ExtensionChoice
    {
        foreach ($this->choices as $choice) {
            if ($choice->value === $value) {
                return $choice;
            }
        }

        return null;
    }
}
