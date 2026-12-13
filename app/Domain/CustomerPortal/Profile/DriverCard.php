<?php

declare(strict_types=1);

namespace App\Domain\CustomerPortal\Profile;

use Carbon\CarbonImmutable;

/**
 * Conducteur supplémentaire de la fiche (L-03). `editable` : jamais cité dans un contrat ;
 * sinon la modification passe par l'agence (le contrat garde le conducteur contrôlé).
 */
final readonly class DriverCard
{
    public function __construct(
        public string $publicId,
        public string $name,
        public ?CarbonImmutable $licenseExpiresOn,
        public bool $editable,
    ) {}
}
