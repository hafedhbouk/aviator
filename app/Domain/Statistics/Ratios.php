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

    /**
     * Variation par rapport à N-1, en % à une décimale : `(N − N-1) ÷ |N-1| × 100` ; null
     * sans valeur N-1 (pas d'historique) ou quand N-1 est nul.
     */
    public static function variation(BigDecimal|Money|int|null $current, BigDecimal|Money|int|null $previous): ?string
    {
        if ($current === null || $previous === null) {
            return null;
        }

        $previous = self::decimal($previous);

        if ($previous->isZero()) {
            return null;
        }

        return (string) self::decimal($current)->minus($previous)->multipliedBy(100)->dividedBy($previous->abs(), 1, RoundingMode::HalfUp);
    }

    /** Écart en points entre deux pourcentages (« +4 pts ») ; null si l'un manque. */
    public static function pointsDifference(?string $current, ?string $previous): ?string
    {
        if ($current === null || $previous === null) {
            return null;
        }

        return (string) BigDecimal::of($current)->minus(BigDecimal::of($previous))->toScale(1, RoundingMode::HalfUp);
    }

    private static function decimal(BigDecimal|Money|int $value): BigDecimal
    {
        return $value instanceof Money ? $value->toBigDecimal() : BigDecimal::of($value);
    }
}
