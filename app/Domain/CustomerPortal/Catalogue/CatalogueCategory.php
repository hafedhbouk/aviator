<?php

declare(strict_types=1);

namespace App\Domain\CustomerPortal\Catalogue;

use App\Enums\FuelType;
use App\Enums\Transmission;
use App\Support\Money\Money;

/**
 * Catégorie présentée sur le catalogue public (L-06) : contenus saisis par l'admin du
 * siège (D121) et prix « à partir de » lu dans les grilles (StartingPrice). Aucun
 * identifiant interne : la catégorie est désignée par son code. Caractéristiques et galerie
 * de modèles (D133, lot R3) : une valeur absente n'est pas affichée.
 */
final readonly class CatalogueCategory
{
    /**
     * @param  list<string>  $equipment
     * @param  string|null  $photoUrl  adresse relative, servie depuis le domaine de la page (CSP « img-src 'self' »)
     * @param  string  $illustration  illustration de repli (citadine, berline, suv, utilitaire)
     * @param  list<array{url: string, model: string}>  $gallery  photos de modèles, adresses relatives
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
        public ?int $seats = null,
        public ?int $luggage = null,
        public ?int $doors = null,
        public ?Transmission $transmission = null,
        public ?FuelType $fuel = null,
        public ?bool $airConditioning = null,
        public ?string $badge = null,
        public array $gallery = [],
    ) {}

    /** Moins de places que ce seuil : « 4 ou 5 » ; au-delà : « 7 et plus » (filtre des places). */
    public const LARGE_SEATS = 6;

    public function isLarge(): bool
    {
        return $this->seats !== null && $this->seats >= self::LARGE_SEATS;
    }
}
