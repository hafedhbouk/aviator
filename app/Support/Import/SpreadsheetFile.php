<?php

declare(strict_types=1);

namespace App\Support\Import;

use DateTimeInterface;
use Generator;
use Illuminate\Support\Str;
use OpenSpout\Common\Entity\Row;
use OpenSpout\Reader\CSV\Options as CsvOptions;
use OpenSpout\Reader\CSV\Reader as CsvReader;
use OpenSpout\Reader\XLSX\Options as XlsxOptions;
use OpenSpout\Reader\XLSX\Reader as XlsxReader;

/**
 * Fichier tableur d'import : `.xlsx` (première feuille) ou `.csv` (UTF-8, séparateur
 * `;`). Première ligne : en-têtes, dans n'importe quel ordre, reconnus sans tenir compte
 * des accents, de la casse ni de la ponctuation, avec les synonymes du modèle de
 * colonnes ; colonnes inconnues ignorées et signalées. Lignes vides sautées.
 *
 * Commun à l'import des clients (phase 7, D63) et à la reprise des données (phase 10,
 * D95). Lecture en flux (OpenSpout) : aucun fichier entier en mémoire.
 */
final class SpreadsheetFile
{
    public const EXTENSIONS = ['xlsx', 'csv'];

    /**
     * @param  array<string, list<string>>  $model  colonnes du modèle => en-têtes reconnus (normalisés)
     * @param  array<int, string>  $columns  position => colonne du modèle
     * @param  list<string>  $ignored  en-têtes ignorés, tels qu'écrits dans le fichier
     */
    private function __construct(
        public readonly string $path,
        public readonly string $extension,
        public readonly array $model,
        public readonly array $columns,
        public readonly array $ignored,
        public readonly int $rowCount,
    ) {}

    /**
     * Ouvre le fichier, contrôle ses en-têtes et compte ses lignes.
     *
     * @param  array<string, list<string>>  $model  colonnes du modèle => en-têtes reconnus (normalisés)
     * @param  list<string>  $required  colonnes sans lesquelles le fichier est refusé
     * @param  (callable(list<string>): void)|null  $headerCheck  contrôle propre au modèle, sur les colonnes reconnues
     * @param  string  $emptyMessage  motif quand aucune ligne ne suit les en-têtes
     *
     * @throws SpreadsheetFileException
     */
    public static function open(
        string $path,
        string $extension,
        array $model,
        array $required,
        int $maxRows,
        string $emptyMessage,
        ?callable $headerCheck = null,
    ): self {
        $extension = mb_strtolower($extension);

        if (! in_array($extension, self::EXTENSIONS, true)) {
            throw new SpreadsheetFileException('format non reconnu : fichier Excel (.xlsx) ou CSV (.csv) seulement');
        }

        $header = null;
        $count = 0;

        foreach (self::rawRows($path, $extension) as $cells) {
            if ($header === null) {
                $header = $cells;

                continue;
            }

            if (self::isEmpty($cells)) {
                continue;
            }

            if (++$count > $maxRows) {
                throw new SpreadsheetFileException('plus de '.$maxRows.' lignes : découpez le fichier');
            }
        }

        if ($header === null || self::isEmpty($header)) {
            throw new SpreadsheetFileException('fichier vide ou sans ligne d\'en-têtes');
        }

        [$columns, $ignored] = self::mapHeader($header, $model);
        $missing = array_diff($required, $columns);

        if ($missing !== []) {
            throw new SpreadsheetFileException('colonne obligatoire absente : '.implode(', ', $missing).' (voir le modèle de colonnes)');
        }

        if ($headerCheck !== null) {
            $headerCheck(array_values($columns));
        }

        if ($count === 0) {
            throw new SpreadsheetFileException($emptyMessage);
        }

        return new self($path, $extension, $model, $columns, $ignored, $count);
    }

    /**
     * Lignes de données, par numéro de ligne du fichier (en-têtes en ligne 1), lignes
     * vides sautées. Valeurs par colonne du modèle : texte sans espaces autour, date
     * d'une cellule Excel de type date, ou null si vide ou absente du fichier.
     *
     * @return Generator<int, array<string, string|DateTimeInterface|null>>
     *
     * @throws SpreadsheetFileException
     */
    public function rows(): Generator
    {
        $first = true;

        foreach (self::rawRows($this->path, $this->extension) as $line => $cells) {
            if ($first) {
                $first = false;

                continue;
            }

            if (self::isEmpty($cells)) {
                continue;
            }

            $values = array_fill_keys(array_keys($this->model), null);

            foreach ($this->columns as $position => $column) {
                $values[$column] = $cells[$position] ?? null;
            }

            yield $line => $values;
        }
    }

    /** Nombre de colonnes du modèle reconnues dans le fichier. */
    public function recognizedCount(): int
    {
        return count($this->columns);
    }

    public function hasColumn(string $column): bool
    {
        return in_array($column, $this->columns, true);
    }

    /** « N° de pièce », « Téléphone », « E-mail » => « n_de_piece », « telephone », « e_mail ». */
    public static function normalize(string $title): string
    {
        $ascii = mb_strtolower(Str::ascii(str_replace('°', '', $title)));

        return trim((string) preg_replace('/[^a-z0-9]+/', '_', $ascii), '_');
    }

    /**
     * Garde-fou avant toute lecture (D148) : taille du fichier, puis, pour un fichier Excel,
     * taille totale de l'archive une fois décompressée, lue dans l'index du ZIP sans rien
     * décompresser. Un fichier piégé pour saturer la mémoire est refusé avant le lecteur.
     *
     * @throws SpreadsheetFileException
     */
    private static function assertSize(string $path, string $extension, string $unreadable): void
    {
        $maxKb = (int) config('aviator.import.max_file_kb', 5120);
        $size = @filesize($path);

        if ($size === false) {
            throw new SpreadsheetFileException($unreadable);
        }

        if ($size > $maxKb * 1024) {
            throw new SpreadsheetFileException('fichier trop volumineux : '.intdiv($maxKb, 1024).' Mo au plus, découpez le fichier');
        }

        if ($extension !== 'xlsx') {
            return;
        }

        $zip = new \ZipArchive;
        if ($zip->open($path, \ZipArchive::RDONLY) !== true) {
            throw new SpreadsheetFileException($unreadable);
        }

        try {
            $maxBytes = (int) config('aviator.import.max_xlsx_uncompressed_mb', 40) * 1024 * 1024;
            $total = 0;

            for ($index = 0; $index < $zip->numFiles; $index++) {
                $stat = $zip->statIndex($index);
                $total += $stat === false ? 0 : (int) $stat['size'];

                if ($total > $maxBytes) {
                    throw new SpreadsheetFileException('fichier trop volumineux une fois décompressé : découpez le fichier ou enregistrez-le de nouveau');
                }
            }
        } finally {
            $zip->close();
        }
    }

    /**
     * @return Generator<int, list<string|DateTimeInterface|null>>
     *
     * @throws SpreadsheetFileException
     */
    private static function rawRows(string $path, string $extension): Generator
    {
        $unreadable = 'fichier illisible : enregistrez-le de nouveau au format '.mb_strtoupper($extension);
        self::assertSize($path, $extension, $unreadable);
        $reader = self::reader($extension);

        try {
            $reader->open($path);
        } catch (\Throwable) {
            try {
                $reader->close();
            } catch (\Throwable) {
                // Rien à fermer.
            }

            throw new SpreadsheetFileException($unreadable);
        }

        try {
            foreach ($reader->getSheetIterator() as $sheet) {
                $line = 0;

                /** @var Row $row */
                foreach ($sheet->getRowIterator() as $row) {
                    $line++;

                    yield $line => array_map(self::cell(...), $row->toArray());
                }

                // Première feuille seulement.
                break;
            }
        } catch (SpreadsheetFileException $exception) {
            throw $exception;
        } catch (\Throwable) {
            throw new SpreadsheetFileException($unreadable);
        } finally {
            $reader->close();
        }
    }

    private static function reader(string $extension): CsvReader|XlsxReader
    {
        if ($extension === 'csv') {
            $options = new CsvOptions;
            $options->FIELD_DELIMITER = ';';
            $options->SHOULD_PRESERVE_EMPTY_ROWS = true;

            return new CsvReader($options);
        }

        $options = new XlsxOptions;
        $options->SHOULD_PRESERVE_EMPTY_ROWS = true;

        return new XlsxReader($options);
    }

    /**
     * Valeur d'une cellule. Un nombre entier saisi comme nombre dans Excel (téléphone,
     * pièce) est rendu sans décimale ; un zéro initial perdu par Excel n'est pas deviné.
     */
    private static function cell(mixed $value): string|DateTimeInterface|null
    {
        if ($value instanceof DateTimeInterface) {
            return $value;
        }

        if (is_int($value)) {
            return (string) $value;
        }

        if (is_float($value)) {
            return fmod($value, 1.0) === 0.0 ? sprintf('%.0f', $value) : (string) $value;
        }

        if (is_bool($value)) {
            return $value ? '1' : '0';
        }

        if (! is_string($value)) {
            return null;
        }

        // Espace insécable et BOM d'un CSV enregistré par Excel.
        $value = trim(str_replace(["\u{FEFF}", "\u{00A0}"], ['', ' '], $value));

        return $value === '' ? null : $value;
    }

    /**
     * @param  list<string|DateTimeInterface|null>  $cells
     */
    private static function isEmpty(array $cells): bool
    {
        foreach ($cells as $cell) {
            if ($cell !== null) {
                return false;
            }
        }

        return true;
    }

    /**
     * @param  list<string|DateTimeInterface|null>  $header
     * @param  array<string, list<string>>  $model
     * @return array{0: array<int, string>, 1: list<string>}
     */
    private static function mapHeader(array $header, array $model): array
    {
        $known = [];
        foreach ($model as $column => $aliases) {
            foreach ($aliases as $alias) {
                $known[$alias] = $column;
            }
        }

        $columns = [];
        $ignored = [];

        foreach ($header as $position => $title) {
            if (! is_string($title)) {
                continue;
            }

            $column = $known[self::normalize($title)] ?? null;

            if ($column === null || in_array($column, $columns, true)) {
                $ignored[] = Str::limit($title, 40);

                continue;
            }

            $columns[$position] = $column;
        }

        return [$columns, $ignored];
    }
}
