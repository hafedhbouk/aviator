<?php

declare(strict_types=1);

namespace App\Domain\CustomerPortal\Rentals;

/**
 * PDF remis au client : généré (`bytes`) ou exemplaire figé du disque privé (`path`).
 */
final readonly class RentalDocument
{
    public function __construct(
        public string $filename,
        public ?string $bytes = null,
        public ?string $path = null,
    ) {}
}
