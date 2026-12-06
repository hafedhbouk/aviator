<?php

declare(strict_types=1);

namespace App\Domain\Expenses;

use App\Support\Money\Money;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;

/**
 * Montants d'une dépense (E18, D68) : transcription de la pièce du fournisseur. Le taux est
 * celui qui figure sur la pièce (0 à 100 %) ; la TVA proposée est HT × taux, arrondie à
 * 3 décimales, et peut être corrigée pour coller à la pièce ; TTC = HT + TVA.
 * Aucune règle fiscale propre à Aviator.
 */
final readonly class ExpenseAmounts
{
    private function __construct(
        public Money $excludingTax,
        public string $taxRate,
        public Money $tax,
        public Money $includingTax,
    ) {}

    public static function proposedTax(Money $excludingTax, string $taxRate): Money
    {
        return $excludingTax->multipliedBy(BigDecimal::of($taxRate)->dividedBy(100, 6, RoundingMode::HalfUp), RoundingMode::HalfUp);
    }

    /**
     * @param  Money|null  $tax  TVA de la pièce ; nulle : TVA proposée
     */
    public static function of(Money $excludingTax, string $taxRate, ?Money $tax = null): self
    {
        $rate = BigDecimal::of($taxRate)->toScale(4, RoundingMode::HalfUp);
        $tax ??= self::proposedTax($excludingTax, (string) $rate);

        return new self($excludingTax, (string) $rate, $tax, $excludingTax->plus($tax));
    }
}
