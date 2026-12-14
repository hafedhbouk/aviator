<?php

declare(strict_types=1);

namespace App\Enums;

/**
 * Emplacement d'une pièce dans « Mes documents » (C-Compte, L-04) : le permis, ou une pièce
 * d'identité (carte d'identité, passeport ou carte de séjour). Valeur = segment d'adresse.
 */
enum CustomerDocumentSlot: string
{
    case License = 'permis';
    case Identity = 'identite';

    public function label(): string
    {
        return match ($this) {
            self::License => 'Permis de conduire',
            self::Identity => 'Pièce d\'identité',
        };
    }

    /**
     * @return list<CustomerDocumentType>
     */
    public function types(): array
    {
        return match ($this) {
            self::License => [CustomerDocumentType::License],
            self::Identity => [CustomerDocumentType::Cin, CustomerDocumentType::Passport, CustomerDocumentType::ResidencePermit],
        };
    }
}
