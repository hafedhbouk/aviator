<?php

declare(strict_types=1);

namespace App\Support\Ui;

use Brick\Math\BigDecimal;

/**
 * Ligne de variation d'une tuile (docs/ui/02-composants.md §4, x-av.kpi-tile) :
 * « ▲ +9,4 % vs N-1 », « ▲ +4 pts vs N-1 », « ▼ −6 vs N-1 », « ● stable », ou « — vs N-1 »
 * sans historique. La couleur suit le sens métier (`higherIsBetter`), pas le signe.
 * Les écarts sont calculés en amont (App\Domain\Statistics\Ratios) : ici, seulement le texte.
 */
final class Variation
{
    public const PERCENT = '%';

    public const POINTS = 'pts';

    public const DAYS = 'j';

    public const COUNT = '';

    /**
     * @return array{text: string, tone: ?Tone}
     */
    public static function of(?string $difference, bool $higherIsBetter = true, string $unit = self::PERCENT, string $suffix = 'vs N-1'): array
    {
        if ($difference === null) {
            return ['text' => rtrim('— '.$suffix), 'tone' => null];
        }

        $value = BigDecimal::of($difference);

        if ($value->isZero()) {
            return ['text' => '● stable', 'tone' => Tone::Neutral];
        }

        $up = $value->isPositive();
        $number = ($up ? '+' : '−').Format::number((string) $value->abs());
        $unitText = match ($unit) {
            self::COUNT => '',
            self::PERCENT => "\u{202F}%",
            default => ' '.$unit,
        };

        return [
            'text' => rtrim(($up ? '▲ ' : '▼ ').$number.$unitText.' '.$suffix),
            'tone' => $up === $higherIsBetter ? Tone::Success : Tone::Danger,
        ];
    }
}
