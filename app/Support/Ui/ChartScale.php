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

    /** Nombre d'intervalles de l'axe d'une courbe (5 graduations, 0 compris). */
    public const AXIS_STEPS = 4;

    /**
     * Haut de l'axe d'une courbe : 4 pas ronds (1 ; 2 ; 2,5 ou 5 × 10ⁿ) qui couvrent la plus
     * grande valeur (« 48 250 » → pas de 20 000 → « 80 000 ») ; 4 si tout est nul.
     *
     * @param  array<array-key, BigDecimal|Money|int|string|null>  $values
     */
    public static function niceMax(array $values): BigDecimal
    {
        $top = array_reduce(array_map(self::decimal(...), $values), fn (BigDecimal $carry, BigDecimal $value): BigDecimal => BigDecimal::max($carry, $value->abs()), BigDecimal::zero());
        $raw = $top->dividedBy(self::AXIS_STEPS, 3, RoundingMode::Up);

        if (! $raw->isPositive()) {
            return BigDecimal::of(self::AXIS_STEPS);
        }

        // 10ⁿ⁻¹ pour une partie entière de n chiffres (12 063 → 10 000) ; 1 sous 10.
        $digits = strlen((string) $raw->toScale(0, RoundingMode::Down));
        $power = BigDecimal::of('1'.str_repeat('0', max(0, $digits - 1)));

        foreach (['1', '2', '2.5', '5', '10'] as $factor) {
            $step = $power->multipliedBy($factor);
            if ($step->isGreaterThanOrEqualTo($raw)) {
                return $step->multipliedBy(self::AXIS_STEPS)->strippedOfTrailingZeros();
            }
        }

        return $power->multipliedBy(10 * self::AXIS_STEPS);
    }

    /**
     * Points d'une courbe dans un repère 0–100 × 0–100 (y vers le bas) : « 0.0,62.5 9.1,58.0 … ».
     *
     * @param  list<BigDecimal|Money|int|string|null>  $values
     */
    public static function polyline(array $values, BigDecimal $max): string
    {
        $count = count($values);
        $points = [];

        foreach ($values as $index => $value) {
            // Point au milieu de sa colonne : les zones de survol (une par point) tombent juste.
            $x = BigDecimal::of($index)->multipliedBy(2)->plus(1)->multipliedBy(50)->dividedBy($count, 1, RoundingMode::HalfUp);
            $ratio = $max->isZero() ? BigDecimal::zero() : self::decimal($value)->multipliedBy(100)->dividedBy($max, 1, RoundingMode::HalfUp);
            $points[] = $x->toScale(1).','.BigDecimal::of(100)->minus(BigDecimal::min(BigDecimal::of(100), $ratio))->toScale(1);
        }

        return implode(' ', $points);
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
