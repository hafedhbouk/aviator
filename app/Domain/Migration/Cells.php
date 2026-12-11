<?php

declare(strict_types=1);

namespace App\Domain\Migration;

use App\Support\Money\AmountInput;
use App\Support\Money\Money;
use Carbon\CarbonImmutable;
use DateTimeInterface;
use Illuminate\Support\Str;
use InvalidArgumentException;

/**
 * Lecture des cellules d'une ligne de reprise (D95), commune à tous les types : texte,
 * entier, montant, date, date et heure, valeur d'une liste. Chaque erreur est ajoutée
 * aux anomalies de la ligne avec le nom de la colonne, **sans recopier la valeur**.
 * Formats du modèle (docs/reprise/modeles_fichiers.md) : dates `JJ/MM/AAAA`, dates et
 * heures `JJ/MM/AAAA HH:MM` (heure de Tunis), montants au millime sans séparateur de
 * milliers, virgule ou point décimal.
 */
final class Cells
{
    /** @var list<string> */
    private array $anomalies = [];

    /**
     * @param  array<string, string|DateTimeInterface|null>  $values
     */
    public function __construct(private readonly array $values) {}

    /**
     * @return list<string>
     */
    public function anomalies(): array
    {
        return $this->anomalies;
    }

    public function fail(string $message): void
    {
        $this->anomalies[] = $message;
    }

    public function text(string $column, bool $required = false, int $max = 255): ?string
    {
        $value = $this->values[$column] ?? null;
        $value = $value instanceof DateTimeInterface ? null : $value;

        if ($value === null || trim($value) === '') {
            if ($required) {
                $this->anomalies[] = "« {$column} » absent";
            }

            return null;
        }

        $value = trim($value);

        if (mb_strlen($value) > $max) {
            $this->anomalies[] = "« {$column} » : {$max} caractères au plus";

            return null;
        }

        return $value;
    }

    public function integer(string $column, bool $required = false, int $min = 0, int $max = PHP_INT_MAX): ?int
    {
        $text = $this->text($column, $required);

        if ($text === null) {
            return null;
        }

        $digits = (string) preg_replace('/[\s\x{00A0}\x{202F}]+/u', '', $text);

        if (preg_match('/^\d{1,10}$/', $digits) !== 1 || (int) $digits < $min || (int) $digits > $max) {
            $this->anomalies[] = "« {$column} » : nombre entier de {$min} à ".number_format($max, 0, ',', ' ').' attendu';

            return null;
        }

        return (int) $digits;
    }

    /** Taux ou nombre décimal positif, au plus 4 décimales (« 9,25 »), rendu avec un point. */
    public function decimal(string $column, bool $required = false): ?string
    {
        $text = $this->text($column, $required);

        if ($text === null) {
            return null;
        }

        if (preg_match('/^\d{1,2}([.,]\d{1,4})?$/', $text) !== 1) {
            $this->anomalies[] = "« {$column} » : nombre décimal attendu (par exemple 9,25)";

            return null;
        }

        return str_replace(',', '.', $text);
    }

    public function amount(string $column, bool $required = false): ?Money
    {
        $text = $this->text($column, $required);

        if ($text === null) {
            return null;
        }

        try {
            return AmountInput::parse($text);
        } catch (InvalidArgumentException) {
            $this->anomalies[] = "« {$column} » : montant non valide (chiffres, virgule décimale, 3 décimales au plus, sans séparateur de milliers)";

            return null;
        }
    }

    public function date(string $column, bool $required = false): ?CarbonImmutable
    {
        $value = $this->values[$column] ?? null;

        if ($value instanceof DateTimeInterface) {
            return CarbonImmutable::instance($value)->shiftTimezone(config('app.timezone'))->startOfDay();
        }

        $text = $this->text($column, $required);

        if ($text === null) {
            return null;
        }

        $date = self::parseDate($text);

        if ($date === null) {
            $this->anomalies[] = "« {$column} » : date non valide (JJ/MM/AAAA)";
        }

        return $date;
    }

    public function dateTime(string $column, bool $required = false): ?CarbonImmutable
    {
        $value = $this->values[$column] ?? null;

        if ($value instanceof DateTimeInterface) {
            return CarbonImmutable::instance($value)->shiftTimezone(config('app.timezone'))->startOfMinute();
        }

        $text = $this->text($column, $required);

        if ($text === null) {
            return null;
        }

        if (preg_match('#^(\d{1,2})/(\d{1,2})/(\d{4})\s+(\d{1,2})[:h](\d{2})$#', $text, $parts) === 1
            && checkdate((int) $parts[2], (int) $parts[1], (int) $parts[3]) && (int) $parts[4] < 24 && (int) $parts[5] < 60) {
            return CarbonImmutable::create((int) $parts[3], (int) $parts[2], (int) $parts[1], (int) $parts[4], (int) $parts[5], 0, config('app.timezone'));
        }

        $this->anomalies[] = "« {$column} » : date et heure non valides (JJ/MM/AAAA HH:MM)";

        return null;
    }

    /**
     * Valeur d'une liste, comparée sans accents ni casse.
     *
     * @template T
     *
     * @param  array<string, T>  $choices  valeur du fichier (normalisée) => valeur de l'application
     * @return T|null
     */
    public function choice(string $column, array $choices, bool $required = false): mixed
    {
        $text = $this->text($column, $required);

        if ($text === null) {
            return null;
        }

        $key = self::key($text);

        if (! array_key_exists($key, $choices)) {
            $this->anomalies[] = "« {$column} » : valeur hors de la liste (".implode(', ', array_keys($choices)).')';

            return null;
        }

        return $choices[$key];
    }

    /** « Électrique », « Lea sing » => « electrique », « lea_sing ». */
    public static function key(string $value): string
    {
        return trim((string) preg_replace('/[^a-z0-9]+/', '_', mb_strtolower(Str::ascii($value))), '_');
    }

    private static function parseDate(string $value): ?CarbonImmutable
    {
        if (preg_match('#^(\d{1,2})/(\d{1,2})/(\d{4})$#', $value, $parts) === 1 && checkdate((int) $parts[2], (int) $parts[1], (int) $parts[3])) {
            $date = CarbonImmutable::create((int) $parts[3], (int) $parts[2], (int) $parts[1], 0, 0, 0, config('app.timezone'));
        } elseif (preg_match('#^(\d{4})-(\d{2})-(\d{2})$#', $value, $parts) === 1 && checkdate((int) $parts[2], (int) $parts[3], (int) $parts[1])) {
            $date = CarbonImmutable::create((int) $parts[1], (int) $parts[2], (int) $parts[3], 0, 0, 0, config('app.timezone'));
        } else {
            return null;
        }

        return $date !== null && $date->year >= 1950 && $date->year <= 2100 ? $date : null;
    }
}
