<?php

declare(strict_types=1);

namespace App\Domain\Statistics;

use App\Support\Money\Money;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;

/**
 * Divisions des statistiques (D82), toujours en `brick/math` : montants à 3 décimales,
 * pourcentages à 1 décimale, arrondi au plus proche ; null quand le diviseur est nul
 * (l'écran affiche « — »).
 */
final class Ratios
{
    /** `$part ÷ $whole × 100`, à une décimale. */
    public static function percent(BigDecimal|Money|int $part, BigDecimal|Money|int $whole): ?string
    {
        $whole = self::decimal($whole);

        if ($whole->isZero()) {
            return null;
        }

        return (string) self::decimal($part)->multipliedBy(100)->dividedBy($whole, 1, RoundingMode::HalfUp);
    }

    /** Montant ÷ quantité (par jour, par km…), à 3 décimales. */
    public static function amountPer(Money $amount, BigDecimal|int $quantity): ?Money
    {
        $quantity = self::decimal($quantity);

        if ($quantity->isZero()) {
            return null;
        }

        return Money::of($amount->toBigDecimal()->dividedBy($quantity, 3, RoundingMode::HalfUp));
    }

    private static function decimal(BigDecimal|Money|int $value): BigDecimal
    {
        return $value instanceof Money ? $value->toBigDecimal() : BigDecimal::of($value);
    }
}
