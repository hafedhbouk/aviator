<?php

declare(strict_types=1);

namespace App\Enums;

/**
 * Segments de clients (K-16, D64), calculés à la demande par App\Domain\Crm\CustomerSegments ;
 * réservés au super admin (D15).
 */
enum CustomerSegment: string
{
    case Loyal = 'loyal';
    case Best = 'best';
    case Companies = 'companies';
    case Individuals = 'individuals';
    case Inactive = 'inactive';

    public function label(): string
    {
        return match ($this) {
            self::Loyal => 'Fidèles',
            self::Best => 'Meilleurs clients',
            self::Companies => 'Entreprises',
            self::Individuals => 'Particuliers',
            self::Inactive => 'Inactifs',
        };
    }
}
