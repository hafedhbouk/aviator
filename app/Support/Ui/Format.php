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

    /**
     * Nombre décimal reçu en texte (« 5.4 », « -12000 ») : « 5,4 », « −12 000 » ; espace
     * fine insécable des milliers, signe moins typographique, jamais de float.
     */
    public static function number(?string $value, string $empty = '—', bool $signed = false): string
    {
        if ($value === null || $value === '') {
            return $empty;
        }

        $negative = str_starts_with($value, '-');
        [$integer, $decimals] = array_pad(explode('.', ltrim($value, '-+')), 2, null);
        $groups = array_map('strrev', array_reverse(str_split(strrev($integer), 3)));
        $sign = $negative ? "\u{2212}" : ($signed && trim($value, '0.-+') !== '' ? '+' : '');

        return $sign.implode("\u{202F}", $groups).($decimals !== null ? ','.$decimals : '');
    }

    /** Pourcentage à une décimale : « 71,3 % » ; `signed` : « +38,0 % ». */
    public static function percent(?string $value, string $empty = '—', bool $signed = false): string
    {
        return $value === null || $value === '' ? $empty : self::number($value, $empty, $signed)."\u{202F}%";
    }

    /** Durée en jours : « 5,4 j », ou « 5,4 jours » (`long`). */
    public static function days(?string $value, string $empty = '—', bool $long = false): string
    {
        return $value === null || $value === '' ? $empty : self::number($value).($long ? ' jours' : ' j');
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
