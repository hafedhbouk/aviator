<?php

declare(strict_types=1);

namespace App\Enums;

/**
 * Nature du montant d'une intervention (BO-Intervention) : devis ou facture du fournisseur.
 */
enum MaintenanceAmountKind: string
{
    case Quote = 'quote';
    case Invoice = 'invoice';

    public function label(): string
    {
        return match ($this) {
            self::Quote => 'Devis',
            self::Invoice => 'Facture',
        };
    }
}
