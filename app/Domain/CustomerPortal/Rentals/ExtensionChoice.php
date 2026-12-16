<?php

declare(strict_types=1);

namespace App\Domain\CustomerPortal\Rentals;

use Carbon\CarbonImmutable;

/**
 * Nouvelle date de retour proposée au client, avec la disponibilité du véhicule lue tout de
 * suite (L-15) ; `value` est la valeur envoyée par le formulaire.
 */
final readonly class ExtensionChoice
{
    public function __construct(
        public CarbonImmutable $endsAt,
        public int $addedDays,
        public bool $available,
        public string $value,
    ) {}
}
