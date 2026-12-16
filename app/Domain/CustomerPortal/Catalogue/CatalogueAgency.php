<?php

declare(strict_types=1);

namespace App\Domain\CustomerPortal\Catalogue;

/**
 * Agence proposée sur l'espace client : code public (adresse de la page), nom, ville et
 * téléphone (écran « Contactez l'agence », D115), adresse (Mes locations, L-14).
 * Aucune donnée interne (identifiant, utilisateurs) ne sort du domaine.
 */
final readonly class CatalogueAgency
{
    public function __construct(
        public string $code,
        public string $name,
        public string $city,
        public ?string $phone = null,
        public ?string $address = null,
    ) {}
}
