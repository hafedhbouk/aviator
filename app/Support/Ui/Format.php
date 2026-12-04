<?php

declare(strict_types=1);

namespace App\Support\Ui;

use App\Support\Money\Money;
use DateTimeInterface;
use Illuminate\Support\Carbon;

/**
 * Formatage unique des valeurs affichées (docs/ui/01-fondations.md §2) : montants
 * « 1 250,500 DT », dates JJ/MM/AAAA, heures HH:MM (24 h), jours abrégés « sam. 12/12 »,
 * kilométrages « 48 350 km ». Toujours à l'heure de Tunis. Jamais de formatage dans la vue.
 */
final class Format
{
    public static function money(Money|string|int|null $amount, string $empty = '—'): string
    {
        if ($amount === null || $amount === '') {
            return $empty;
        }

        return ($amount instanceof Money ? $amount : Money::of($amount))->format();
    }

    public static function date(?DateTimeInterface $date, string $empty = '—'): string
    {
        return $date === null ? $empty : self::local($date)->format('d/m/Y');
    }

    public static function time(?DateTimeInterface $date, string $empty = '—'): string
    {
        return $date === null ? $empty : self::local($date)->format('H:i');
    }

    public static function dateTime(?DateTimeInterface $date, string $empty = '—'): string
    {
        return $date === null ? $empty : self::local($date)->format('d/m/Y H:i');
    }

    /**
     * Jour abrégé : « sam. 12/12 ».
     */
    public static function shortDay(?DateTimeInterface $date, string $empty = '—'): string
    {
        if ($date === null) {
            return $empty;
        }

        $local = self::local($date);

        return $local->locale('fr')->isoFormat('ddd').' '.$local->format('d/m');
    }

    /**
     * Date longue d'un titre : « samedi 28 novembre ».
     */
    public static function longDay(DateTimeInterface $date): string
    {
        return self::local($date)->locale('fr')->isoFormat('dddd D MMMM');
    }

    public static function km(?int $km, string $empty = '—'): string
    {
        return $km === null ? $empty : number_format($km, 0, ',', "\u{202F}").' km';
    }

    private static function local(DateTimeInterface $date): Carbon
    {
        return Carbon::instance($date)->timezone((string) config('app.timezone'));
    }
}
