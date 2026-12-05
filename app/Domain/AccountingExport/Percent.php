<?php

declare(strict_types=1);

namespace App\Domain\AccountingExport;

use Brick\Math\BigDecimal;

/**
 * Taux en pourcentage, recopié du document (TVA de la facture ou de la pièce du
 * fournisseur) ; aucun taux n'est calculé ici.
 */
final readonly class Percent
{
    public function __construct(public string $value) {}

    /**
     * Forme courte et stable : « 19 », « 7,5 » (séparateur fourni), sans zéros inutiles.
     */
    public function format(string $decimalSeparator = '.'): string
    {
        $text = (string) BigDecimal::of($this->value);

        if (str_contains($text, '.')) {
            $text = rtrim(rtrim($text, '0'), '.');
        }

        return str_replace('.', $decimalSeparator, $text);
    }
}
