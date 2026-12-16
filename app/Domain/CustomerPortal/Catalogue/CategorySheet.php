<?php

declare(strict_types=1);

namespace App\Domain\CustomerPortal\Catalogue;

use App\Domain\Setup\CategoryRules;
use App\Support\Money\Money;

/**
 * Page publique d'une catégorie (D122, lot S3) : contenus du catalogue, conditions effectives
 * (A-03) et prix « à partir de » dans chaque agence qui la propose. Le prix de la catégorie
 * est le plus bas de ces agences.
 */
final readonly class CategorySheet
{
    /**
     * @param  non-empty-list<array{agency: CatalogueAgency, amount: Money}>  $agencies
     */
    public function __construct(
        public CatalogueCategory $category,
        public CategoryRules $rules,
        public array $agencies,
    ) {}
}
