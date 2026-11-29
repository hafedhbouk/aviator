<?php

declare(strict_types=1);

namespace App\Domain\Billing\ElectronicInvoicing;

use RuntimeException;

/**
 * Transmission refusée : aucun connecteur de facturation électronique n'est activé
 * (E13). Le message s'affiche tel quel.
 */
final class ElectronicInvoicingDisabled extends RuntimeException
{
    public static function make(): self
    {
        return new self('Facturation électronique non activée : aucune facture n\'est transmise à TTN tant que le connecteur n\'est pas livré (Q16, Q84).');
    }
}
