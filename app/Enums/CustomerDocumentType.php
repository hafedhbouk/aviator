<?php

declare(strict_types=1);

namespace App\Enums;

/**
 * Nature d'une pièce envoyée en ligne (L-04, plan de la phase 11 §3).
 */
enum CustomerDocumentType: string
{
    case Cin = 'cin';
    case Passport = 'passport';
    case ResidencePermit = 'residence_permit';
    case License = 'license';

    public function label(): string
    {
        return match ($this) {
            self::Cin => 'Carte d\'identité nationale',
            self::Passport => 'Passeport',
            self::ResidencePermit => 'Carte de séjour',
            self::License => 'Permis de conduire',
        };
    }

    public function slot(): CustomerDocumentSlot
    {
        return $this === self::License ? CustomerDocumentSlot::License : CustomerDocumentSlot::Identity;
    }
}
