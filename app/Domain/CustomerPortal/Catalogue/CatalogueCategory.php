<?php

declare(strict_types=1);

namespace App\Domain\CustomerPortal\Catalogue;

use App\Support\Money\Money;

/**
 * Catégorie présentée sur le catalogue public (L-06) : contenus saisis par l'admin du
 * siège (D121) et prix « à partir de » lu dans les grilles (StartingPrice). Aucun
 * identifiant interne : la catégorie est désignée par son code.
 */
final readonly class CatalogueCategory
{
    /**
     * @param  list<string>  $equipment
     * @param  string|null  $photoUrl  adresse relative, servie depuis le domaine de la page (CSP « img-src 'self' »)
     * @param  string  $illustration  illustration de repli (citadine, berline, suv, utilitaire)
     */
    public function __construct(
        public string $code,
        public string $name,
        public ?string $exampleModels,
        public array $equipment,
        public ?string $description,
        public ?string $photoUrl,
        public string $illustration,
        public Money $fromDailyAmount,
    ) {}
}
