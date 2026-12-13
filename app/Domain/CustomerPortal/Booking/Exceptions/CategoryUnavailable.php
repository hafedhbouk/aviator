<?php

declare(strict_types=1);

namespace App\Domain\CustomerPortal\Booking\Exceptions;

use RuntimeException;

/**
 * La catégorie demandée n'est pas (ou plus) proposée pour cette recherche : inconnue,
 * inactive, sans véhicule libre ou sans prix. Même message dans tous les cas.
 */
final class CategoryUnavailable extends RuntimeException
{
    public static function forSearch(): self
    {
        return new self('Cette catégorie n\'est plus disponible à ces dates.');
    }
}
