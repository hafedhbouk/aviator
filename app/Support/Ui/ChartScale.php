<?php

declare(strict_types=1);

namespace App\Support\Ui;

use App\Support\Money\Money;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;

/**
 * Géométrie des graphiques x-av.chart (D84) : longueur de chaque barre en % de la plus
 * grande valeur absolue, en texte décimal à 0,1 % (« 38.0 »), calculée en `brick/math` :
 * aucun float dans app/ (tests/Arch/NoFloatAmountsTest.php). Les valeurs arrivent déjà
 * calculées (App\Domain\Statistics) ; ce ne sont que des proportions de dessin.
 */
final class ChartScale
{
    /**
     * @param  array<array-key, BigDecimal|Money|int|string|null>  $values
     * @return array<array-key, string> « 0.0 » à « 100.0 » ; une valeur nulle ou absente vaut « 0.0 »
     */
    public static function widths(array $values, BigDecimal|Money|int|string|null $max = null): array
    {
        $decimals = array_map(self::decimal(...), $values);
        $top = $max !== null ? self::decimal($max)->abs() : array_reduce($decimals, fn (BigDecimal $carry, BigDecimal $value): BigDecimal => BigDecimal::max($carry, $value->abs()), BigDecimal::zero());
        $hundred = BigDecimal::of(100);

        return array_map(fn (BigDecimal $value): string => $top->isZero()
            ? '0.0'
            : (string) BigDecimal::min($hundred, $value->abs()->multipliedBy(100)->dividedBy($top, 1, RoundingMode::HalfUp))->toScale(1), $decimals);
    }

    /**
     * Barres divergentes (rentabilité, I-08) : longueur sans signe et sens de la barre.
     *
     * @param  array<array-key, BigDecimal|Money|int|string|null>  $values
     * @return array<array-key, array{width: string, negative: bool, positive: bool}>
     */
    public static function diverging(array $values): array
    {
        $widths = self::widths($values);
        $bars = [];

        foreach ($values as $key => $value) {
            $decimal = self::decimal($value);
            $bars[$key] = ['width' => $widths[$key], 'negative' => $decimal->isNegative(), 'positive' => $decimal->isPositive()];
        }

        return $bars;
    }

    /** Complément à 100 (ordonnée du haut d'une colonne) : « 100 − 62.5 » = « 37.5 ». */
    public static function complement(string $percent): string
    {
        return (string) BigDecimal::of(100)->minus(BigDecimal::of($percent));
    }

    /** La barre a-t-elle une longueur visible ? */
    public static function visible(string $percent): bool
    {
        return BigDecimal::of($percent)->isPositive();
    }

    private static function decimal(BigDecimal|Money|int|string|null $value): BigDecimal
    {
        return match (true) {
            $value === null, $value === '' => BigDecimal::zero(),
            $value instanceof Money => $value->toBigDecimal(),
            default => BigDecimal::of($value),
        };
    }
}
