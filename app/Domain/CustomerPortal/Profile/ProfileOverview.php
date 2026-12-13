<?php

declare(strict_types=1);

namespace App\Domain\CustomerPortal\Profile;

use Carbon\CarbonImmutable;

/**
 * C-Compte (L-03) : en-tête de profil, coordonnées, conducteurs supplémentaires et
 * consentement aux messages commerciaux, lus par MyProfile. Sans fiche rattachée, seules
 * les coordonnées du compte sont connues (`hasRecord` faux).
 */
final readonly class ProfileOverview
{
    /**
     * @param  list<DriverCard>  $drivers
     */
    public function __construct(
        public string $name,
        public ?int $sinceYear,
        public int $rentals,
        public ?string $email,
        public bool $emailVerified,
        public ?string $phone,
        public ?string $address,
        public bool $hasRecord,
        public array $drivers,
        public bool $marketingConsent,
        public ?CarbonImmutable $consentRecordedAt,
    ) {}
}
