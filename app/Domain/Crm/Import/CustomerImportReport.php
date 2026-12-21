<?php

declare(strict_types=1);

namespace App\Domain\Crm\Import;

use App\Enums\CustomerImportOutcome;
use App\Models\CustomerImport;
use App\Support\Files\PrivateFiles;
use App\Support\Files\SpreadsheetWriters;
use Illuminate\Support\Facades\Storage;
use OpenSpout\Common\Entity\Row;
use OpenSpout\Reader\XLSX\Reader;
use OpenSpout\Writer\XLSX\Writer;

/**
 * Rapport d'un import de clients (D63) : une ligne par ligne du fichier (numéro de
 * ligne, client, résultat, détail, traitement), sur le disque privé, réécrit après la
 * simulation puis après l'import. Le détail ne recopie aucune valeur fautive.
 * Téléchargé par le super admin seul, téléchargement journalisé (CustomerImporter).
 *
 * @phpstan-type ReportRow array{line: int, name: string|null, outcome: CustomerImportOutcome, message: string|null}
 */
final class CustomerImportReport
{
    public const DIRECTORY = 'imports/customers';

    private const HEADER = ['Ligne', 'Client', 'Résultat', 'Détail', 'Traitement'];

    /**
     * @param  iterable<ReportRow>  $rows
     */
    public function write(CustomerImport $import, iterable $rows, bool $simulation): string
    {
        $disk = Storage::disk(PrivateFiles::DISK);
        $path = self::DIRECTORY.'/rapport-'.$import->id.'.xlsx';
        $disk->makeDirectory(self::DIRECTORY);

        $writer = new Writer;
        $writer->openToFile($disk->path($path.'.tmp'));
        $writer->addRow(Row::fromValues([
            ($simulation ? 'Simulation' : 'Import').' du fichier « '.$import->original_name.' » ; aucune valeur fautive n\'est recopiée',
        ]));
        $writer->addRow(Row::fromValues(self::HEADER));

        foreach ($rows as $row) {
            $writer->addRow(Row::fromValues([
                $row['line'],
                $row['name'] ?? '(illisible ou vide)',
                $simulation && $row['outcome']->creates() ? ($row['outcome'] === CustomerImportOutcome::Incomplete ? 'Prête, à compléter' : 'Prête') : $row['outcome']->label(),
                $row['message'] ?? '',
                $row['outcome']->treatment(),
            ]));
        }

        SpreadsheetWriters::close($writer);
        $disk->delete($path);
        $disk->move($path.'.tmp', $path);

        return $path;
    }

    /**
     * Lignes du rapport autres que « importée » (doublons, rejets, à compléter), pour
     * le tableau des anomalies de la page.
     *
     * @return list<ReportRow>
     */
    public function anomalies(CustomerImport $import, int $limit): array
    {
        $disk = Storage::disk(PrivateFiles::DISK);

        if ($import->report_path === null || ! $disk->exists($import->report_path)) {
            return [];
        }

        $labels = [];
        foreach (CustomerImportOutcome::cases() as $outcome) {
            $labels[$outcome->label()] = $outcome;
        }
        $labels['Prête'] = CustomerImportOutcome::Imported;
        $labels['Prête, à compléter'] = CustomerImportOutcome::Incomplete;

        $reader = new Reader;
        $reader->open($disk->path($import->report_path));
        $found = [];

        try {
            foreach ($reader->getSheetIterator() as $sheet) {
                foreach ($sheet->getRowIterator() as $index => $row) {
                    $cells = $row->toArray();

                    if ($index <= 2 || ! is_numeric($cells[0] ?? null)) {
                        continue;
                    }

                    $outcome = $labels[(string) ($cells[2] ?? '')] ?? null;

                    if ($outcome === null || $outcome === CustomerImportOutcome::Imported) {
                        continue;
                    }

                    $found[] = [
                        'line' => (int) $cells[0],
                        'name' => ($cells[1] ?? '') === '(illisible ou vide)' ? null : (string) $cells[1],
                        'outcome' => $outcome,
                        'message' => ($cells[3] ?? '') === '' ? null : (string) $cells[3],
                    ];

                    if (count($found) >= $limit) {
                        break 2;
                    }
                }

                break;
            }
        } finally {
            $reader->close();
        }

        return $found;
    }
}
