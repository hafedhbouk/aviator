<?php

declare(strict_types=1);

namespace App\Domain\AccountingExport;

use App\Enums\ExportFormat;
use App\Settings\ExportSettings;
use App\Support\Files\SpreadsheetWriters;
use App\Support\Money\Money;
use Carbon\CarbonImmutable;
use OpenSpout\Common\Entity\Row;
use OpenSpout\Writer\XLSX\Options;
use OpenSpout\Writer\XLSX\Properties;
use OpenSpout\Writer\XLSX\Writer;
use RuntimeException;
use ZipArchive;

/**
 * Écriture d'un journal (D72) : CSV UTF-8 avec BOM ou XLSX, en-tête « Identifiant » puis
 * colonnes du référentiel ; dates, séparateur CSV et séparateur décimal selon les réglages
 * `exports.*` ; montants à 3 décimales, en texte (jamais de flottant). Lignes triées par
 * date puis identifiant (D74).
 *
 * Texte libre neutralisé contre l'injection de formules (voir `neutralized`).
 *
 * Fichier **déterministe** : mêmes lignes et mêmes réglages → mêmes octets, donc même
 * SHA-256 (E20). Pour le XLSX, la date de création du classeur et l'horodatage des
 * entrées de l'archive sont fixés au premier jour du mois exporté.
 */
final class JournalWriter
{
    public function __construct(private readonly ExportSettings $settings) {}

    /**
     * @param  list<string>  $columns
     * @param  list<JournalRow>  $rows
     */
    public function render(array $columns, array $rows, ExportFormat $format, ExportMonth $month): string
    {
        usort($rows, JournalRow::compare(...));

        $lines = [['Identifiant', ...$columns]];

        foreach ($rows as $row) {
            $lines[] = [$row->id, ...array_map(fn (mixed $cell): string => $this->cell($cell), $row->cells)];
        }

        return $format === ExportFormat::Csv ? $this->csv($lines) : $this->xlsx($lines, $month);
    }

    private function cell(mixed $cell): string
    {
        return match (true) {
            $cell === null => '',
            $cell instanceof Money => str_replace('.', $this->settings->decimal_separator, $cell->toDecimalString()),
            $cell instanceof Percent => $cell->format($this->settings->decimal_separator),
            $cell instanceof CarbonImmutable => $cell->setTimezone((string) config('app.timezone'))->format($this->settings->date_format),
            default => self::neutralized((string) $cell),
        };
    }

    /**
     * Texte saisi (nom, libellé, référence) commençant par `=`, `+`, `-`, `@`, une tabulation
     * ou un retour : préfixé d'une apostrophe, pour qu'Excel ou LibreOffice ne l'évaluent pas
     * comme une formule (injection CSV/XLSX). Les montants, taux et dates ne passent pas ici :
     * un montant négatif reste un nombre.
     */
    public static function neutralized(string $value): string
    {
        return $value !== '' && str_contains("=+-@\t\r", $value[0]) ? "'".$value : $value;
    }

    /**
     * @param  list<list<string>>  $lines
     */
    private function csv(array $lines): string
    {
        $separator = $this->settings->csv_separator;
        $out = "\u{FEFF}";

        foreach ($lines as $line) {
            $out .= implode($separator, array_map(fn (string $value): string => $this->csvField($value, $separator), $line))."\r\n";
        }

        return $out;
    }

    private function csvField(string $value, string $separator): string
    {
        if ($value === '' || strpbrk($value, $separator."\"\r\n") === false) {
            return $value;
        }

        return '"'.str_replace('"', '""', $value).'"';
    }

    /**
     * @param  list<list<string>>  $lines
     */
    private function xlsx(array $lines, ExportMonth $month): string
    {
        $raw = (string) tempnam(sys_get_temp_dir(), 'jrn');
        $options = new Options;
        $options->setProperties(new Properties(title: 'Aviator', application: 'Aviator', creator: 'Aviator', lastModifiedBy: 'Aviator'));
        $writer = new Writer($options);
        $writer->openToFile($raw);

        foreach ($lines as $line) {
            $writer->addRow(Row::fromValues($line));
        }

        SpreadsheetWriters::close($writer);

        try {
            return $this->normalizedZip($raw, $month->from->utc());
        } finally {
            @unlink($raw);
        }
    }

    /**
     * Réécrit le classeur avec des dates fixes : contenu identique → octets identiques.
     */
    private function normalizedZip(string $path, CarbonImmutable $at): string
    {
        $source = new ZipArchive;

        if ($source->open($path) !== true) {
            throw new RuntimeException('Classeur illisible.');
        }

        $entries = [];

        for ($i = 0; $i < $source->numFiles; $i++) {
            $name = (string) $source->getNameIndex($i);
            $entries[$name] = (string) $source->getFromIndex($i);
        }

        $source->close();

        $stamp = $at->format('Y-m-d\TH:i:s\Z');
        $entries = array_map(fn (string $content): string => (string) preg_replace(
            '#(<dcterms:(?:created|modified) xsi:type="dcterms:W3CDTF">)[^<]*(</dcterms:)#',
            '${1}'.$stamp.'${2}',
            $content,
        ), $entries);

        $target = (string) tempnam(sys_get_temp_dir(), 'jrz');
        $zip = new ZipArchive;
        $zip->open($target, ZipArchive::OVERWRITE);

        foreach ($entries as $name => $content) {
            $zip->addFromString($name, $content);
            $zip->setCompressionName($name, ZipArchive::CM_DEFLATE);
            $zip->setMtimeName($name, $at->getTimestamp());
        }

        $zip->close();
        $bytes = (string) file_get_contents($target);
        @unlink($target);

        return $bytes;
    }
}
