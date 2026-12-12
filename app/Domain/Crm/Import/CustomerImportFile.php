<?php

declare(strict_types=1);

namespace App\Domain\Crm\Import;

use App\Domain\Crm\Exceptions\CrmException;
use App\Support\Import\SpreadsheetFile;
use App\Support\Import\SpreadsheetFileException;
use DateTimeInterface;
use Generator;

/**
 * Fichier d'import des clients (K-06, D63, modèle `docs/import_clients_modele.md`) :
 * `.xlsx` (première feuille) ou `.csv` (UTF-8, séparateur `;`). Première ligne :
 * en-têtes, dans n'importe quel ordre ; reconnus sans tenir compte des accents, de la
 * casse ni de la ponctuation, avec quelques synonymes. Colonnes inconnues ignorées et
 * signalées. Aucune correspondance manuelle tant que le fichier réel n'est pas connu (Q18).
 * Lecture par App\Support\Import\SpreadsheetFile, commune à la reprise des données (D95).
 */
final class CustomerImportFile
{
    public const EXTENSIONS = SpreadsheetFile::EXTENSIONS;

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
        private readonly SpreadsheetFile $file,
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
        try {
            $file = SpreadsheetFile::open($path, $extension, self::COLUMNS, self::REQUIRED, self::MAX_ROWS,
                'aucune ligne de client sous les en-têtes',
                function (array $columns): void {
                    if (! in_array('nom', $columns, true) && ! in_array('raison_sociale', $columns, true)) {
                        throw new SpreadsheetFileException('ni colonne « nom » ni colonne « raison_sociale » (voir le modèle de colonnes)');
                    }
                });
        } catch (SpreadsheetFileException $exception) {
            throw CrmException::importRefused($exception->getMessage());
        }

        return new self($file, $file->path, $file->extension, $file->columns, $file->ignored, $file->rowCount);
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
        try {
            yield from $this->file->rows();
        } catch (SpreadsheetFileException $exception) {
            throw CrmException::importRefused($exception->getMessage());
        }
    }

    /** Nombre de colonnes du modèle reconnues dans le fichier. */
    public function recognizedCount(): int
    {
        return $this->file->recognizedCount();
    }

    /** « N° de pièce », « Téléphone », « E-mail » => « n_de_piece », « telephone », « e_mail ». */
    public static function normalize(string $title): string
    {
        return SpreadsheetFile::normalize($title);
    }
}
