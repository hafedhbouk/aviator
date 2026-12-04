<?php

declare(strict_types=1);

namespace App\Domain\Crm\Import;

use App\Domain\Crm\Exceptions\CrmException;
use DateTimeInterface;
use Generator;
use Illuminate\Support\Str;
use OpenSpout\Common\Entity\Row;
use OpenSpout\Reader\CSV\Options as CsvOptions;
use OpenSpout\Reader\CSV\Reader as CsvReader;
use OpenSpout\Reader\XLSX\Options as XlsxOptions;
use OpenSpout\Reader\XLSX\Reader as XlsxReader;

/**
 * Fichier d'import des clients (K-06, D63, modèle `docs/import_clients_modele.md`) :
 * `.xlsx` (première feuille) ou `.csv` (UTF-8, séparateur `;`). Première ligne :
 * en-têtes, dans n'importe quel ordre ; reconnus sans tenir compte des accents, de la
 * casse ni de la ponctuation, avec quelques synonymes. Colonnes inconnues ignorées et
 * signalées. Aucune correspondance manuelle tant que le fichier réel n'est pas connu (Q18).
 */
final class CustomerImportFile
{
    public const EXTENSIONS = ['xlsx', 'csv'];

    /** Lignes de données au plus : au-delà, le fichier est refusé (hébergement mutualisé). */
    public const MAX_ROWS = 5000;

    /** Colonnes du modèle => en-têtes reconnus (normalisés). */
    public const COLUMNS = [
        'type' => ['type', 'type_client'],
        'prenom' => ['prenom'],
        'nom' => ['nom', 'nom_de_famille'],
        'raison_sociale' => ['raison_sociale', 'societe'],
        'matricule_fiscal' => ['matricule_fiscal', 'mf'],
        'rne' => ['rne', 'registre_national_des_entreprises'],
        'date_naissance' => ['date_naissance', 'date_de_naissance'],
        'nationalite' => ['nationalite'],
        'telephone' => ['telephone', 'tel', 'gsm', 'mobile'],
        'email' => ['email', 'e_mail', 'mail', 'courriel'],
        'adresse' => ['adresse'],
        'ville' => ['ville'],
        'pays' => ['pays'],
        'type_piece' => ['type_piece', 'type_de_piece'],
        'numero_piece' => ['numero_piece', 'numero_de_piece', 'n_piece', 'n_de_piece'],
        'expiration_piece' => ['expiration_piece', 'validite_piece', 'date_expiration_piece'],
        'numero_permis' => ['numero_permis', 'numero_de_permis', 'n_permis', 'n_de_permis'],
        'date_permis' => ['date_permis', 'date_obtention_permis'],
        'agence_origine' => ['agence_origine', 'agence_d_origine', 'agence'],
        'source' => ['source', 'source_acquisition'],
    ];

    /** Colonnes sans lesquelles le fichier est refusé. */
    private const REQUIRED = ['type', 'agence_origine'];

    /**
     * @param  array<int, string>  $columns  position => colonne du modèle
     * @param  list<string>  $ignored  en-têtes ignorés, tels qu'écrits dans le fichier
     */
    private function __construct(
        public readonly string $path,
        public readonly string $extension,
        public readonly array $columns,
        public readonly array $ignored,
        public readonly int $rowCount,
    ) {}

    /**
     * Ouvre le fichier et contrôle ses en-têtes.
     *
     * @throws CrmException fichier illisible, vide, trop long ou sans colonne obligatoire
     */
    public static function open(string $path, string $extension): self
    {
        $extension = mb_strtolower($extension);

        if (! in_array($extension, self::EXTENSIONS, true)) {
            throw CrmException::importRefused('format non reconnu : fichier Excel (.xlsx) ou CSV (.csv) seulement');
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

            if (++$count > self::MAX_ROWS) {
                throw CrmException::importRefused('plus de '.self::MAX_ROWS.' lignes : découpez le fichier');
            }
        }

        if ($header === null || self::isEmpty($header)) {
            throw CrmException::importRefused('fichier vide ou sans ligne d\'en-têtes');
        }

        [$columns, $ignored] = self::mapHeader($header);
        $missing = array_diff(self::REQUIRED, $columns);

        if ($missing !== []) {
            throw CrmException::importRefused('colonne obligatoire absente : '.implode(', ', $missing).' (voir le modèle de colonnes)');
        }

        if (! in_array('nom', $columns, true) && ! in_array('raison_sociale', $columns, true)) {
            throw CrmException::importRefused('ni colonne « nom » ni colonne « raison_sociale » (voir le modèle de colonnes)');
        }

        if ($count === 0) {
            throw CrmException::importRefused('aucune ligne de client sous les en-têtes');
        }

        return new self($path, $extension, $columns, $ignored, $count);
    }

    /**
     * Lignes de clients, par numéro de ligne du fichier (en-têtes en ligne 1), lignes
     * vides sautées. Valeurs par colonne du modèle : texte sans espaces autour, date
     * d'une cellule Excel de type date, ou null si vide.
     *
     * @return Generator<int, array<string, string|DateTimeInterface|null>>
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

            $values = array_fill_keys(array_keys(self::COLUMNS), null);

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

    /**
     * @return Generator<int, list<string|DateTimeInterface|null>>
     */
    private static function rawRows(string $path, string $extension): Generator
    {
        $reader = self::reader($extension);

        try {
            $reader->open($path);
        } catch (\Throwable) {
            try {
                $reader->close();
            } catch (\Throwable) {
                // Rien à fermer.
            }

            throw CrmException::importRefused('fichier illisible : enregistrez-le de nouveau au format '.mb_strtoupper($extension));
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
        } catch (CrmException $exception) {
            throw $exception;
        } catch (\Throwable) {
            throw CrmException::importRefused('fichier illisible : enregistrez-le de nouveau au format '.mb_strtoupper($extension));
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
     * @return array{0: array<int, string>, 1: list<string>}
     */
    private static function mapHeader(array $header): array
    {
        $known = [];
        foreach (self::COLUMNS as $column => $aliases) {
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

    /** « N° de pièce », « Téléphone », « E-mail » => « n_de_piece », « telephone », « e_mail ». */
    public static function normalize(string $title): string
    {
        $ascii = mb_strtolower(Str::ascii(str_replace('°', '', $title)));

        return trim((string) preg_replace('/[^a-z0-9]+/', '_', $ascii), '_');
    }
}
