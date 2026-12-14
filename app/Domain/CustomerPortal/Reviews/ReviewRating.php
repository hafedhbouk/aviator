<?php

declare(strict_types=1);

namespace App\Domain\CustomerPortal\Reviews;

use Carbon\CarbonImmutable;

/**
 * Note d'un avis (L-19) : 1 à 5 étoiles, libellés de la maquette C-Messages.
 */
final class ReviewRating
{
    public const MIN = 1;

    public const MAX = 5;

    /** @var array<int, string> */
    public const LABELS = [1 => 'Très déçu', 2 => 'Déçu', 3 => 'Correct', 4 => 'Bien', 5 => 'Excellent'];

    public static function label(int $rating): string
    {
        return self::LABELS[$rating] ?? '';
    }

    /** « 4 sur 5 · Bien » */
    public static function aria(int $rating): string
    {
        return $rating.' sur '.self::MAX.' · '.self::label($rating);
    }

    /** « du 21 au 26 février », « du 28 février au 3 mars ». */
    public static function period(CarbonImmutable $from, CarbonImmutable $to): string
    {
        $from = $from->locale('fr');
        $to = $to->locale('fr');

        return $from->isSameMonth($to)
            ? 'du '.$from->day.' au '.$to->day.' '.$to->translatedFormat('F')
            : 'du '.$from->day.' '.$from->translatedFormat('F').' au '.$to->day.' '.$to->translatedFormat('F');
    }
}
