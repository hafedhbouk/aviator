<?php

declare(strict_types=1);

namespace App\Domain\CustomerPortal\Profile;

/**
 * Formulaire d'un conducteur supplémentaire (L-03) : vide pour un ajout, prérempli pour une
 * modification, sans le numéro de permis (chiffré, jamais renvoyé au navigateur).
 *
 * @phpstan-type Values array{first_name: string, last_name: string, birth_date: string, license_issued_on: string, license_expires_on: string, license_country: string}
 */
final readonly class DriverForm
{
    /**
     * @param  Values  $values
     */
    public function __construct(
        public ?string $publicId,
        public array $values,
    ) {}
}
