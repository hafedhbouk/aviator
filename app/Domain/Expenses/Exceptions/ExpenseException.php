<?php

declare(strict_types=1);

namespace App\Domain\Expenses\Exceptions;

use RuntimeException;

/**
 * Refus métier des dépenses (G-04, RG-17), avec un message affichable en français.
 */
final class ExpenseException extends RuntimeException
{
    public static function notAllowed(): self
    {
        return new self('Action non autorisée : saisie d\'une dépense.');
    }

    public static function duplicate(string $document): self
    {
        return new self("Dépense déjà enregistrée : même fournisseur, même pièce ({$document}), même taux et même montant (RG-17).");
    }
}
