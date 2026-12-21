<?php

declare(strict_types=1);

namespace App\Domain\Migration;

use App\Enums\MigrationRowOutcome;
use App\Models\MigrationRun;
use App\Support\Files\PrivateFiles;
use App\Support\Files\SpreadsheetWriters;
use Illuminate\Support\Facades\Storage;
use OpenSpout\Common\Entity\Row;
use OpenSpout\Reader\XLSX\Reader;
use OpenSpout\Writer\XLSX\Writer;

/**
 * Rapport d'anomalies d'un lot de reprise (D95) : une ligne par ligne du fichier (numéro,
 * référence d'origine, libellé, résultat, détail, traitement), sur le disque privé,
 * réécrit après la simulation puis après l'import. Le détail ne recopie aucune valeur
 * fautive. Téléchargé par le super admin seul, téléchargement journalisé (Migrator).
 *
 * @phpstan-type ReportRow array{line: int, reference: string|null, label: string|null, outcome: MigrationRowOutcome, message: string|null}
 */
final class MigrationReport
{
    public const DIRECTORY = 'imports/migration';

    private const HEADER = ['Ligne', 'Référence d\'origine', 'Libellé', 'Résultat', 'Détail', 'Traitement'];

    /**
     * @param  iterable<ReportRow>  $rows
     */
    public function write(MigrationRun $run, iterable $rows, bool $simulation): string
    {
        $disk = Storage::disk(PrivateFiles::DISK);
        $path = self::DIRECTORY.'/rapport-'.$run->id.'.xlsx';
        $disk->makeDirectory(self::DIRECTORY);

        $writer = new Writer;
        $writer->openToFile($disk->path($path.'.tmp'));
        $writer->addRow(Row::fromValues([
            ($simulation ? 'Simulation' : 'Import').' « '.$run->type->label().' », fichier « '.$run->original_name.' » ; aucune valeur fautive n\'est recopiée',
        ]));
        $writer->addRow(Row::fromValues(self::HEADER));

        foreach ($rows as $row) {
            $writer->addRow(Row::fromValues([
                $row['line'],
                $row['reference'] ?? '',
                $row['label'] ?? '',
                $simulation ? $row['outcome']->simulationLabel() : $row['outcome']->label(),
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
     * Lignes ignorées ou rejetées du rapport, pour le tableau des anomalies de la page.
     *
     * @return list<ReportRow>
     */
    public function anomalies(MigrationRun $run, int $limit): array
    {
        $disk = Storage::disk(PrivateFiles::DISK);

        if ($run->report_path === null || ! $disk->exists($run->report_path)) {
            return [];
        }

        $labels = [];
        foreach (MigrationRowOutcome::cases() as $outcome) {
            $labels[$outcome->label()] = $outcome;
            $labels[$outcome->simulationLabel()] = $outcome;
        }

        $reader = new Reader;
        $reader->open($disk->path($run->report_path));
        $found = [];

        try {
            foreach ($reader->getSheetIterator() as $sheet) {
                foreach ($sheet->getRowIterator() as $index => $row) {
                    $cells = $row->toArray();

                    if ($index <= 2 || ! is_numeric($cells[0] ?? null)) {
                        continue;
                    }

                    $outcome = $labels[(string) ($cells[3] ?? '')] ?? null;

                    if ($outcome === null || $outcome === MigrationRowOutcome::Imported) {
                        continue;
                    }

                    $found[] = [
                        'line' => (int) $cells[0],
                        'reference' => ($cells[1] ?? '') === '' ? null : (string) $cells[1],
                        'label' => ($cells[2] ?? '') === '' ? null : (string) $cells[2],
                        'outcome' => $outcome,
                        'message' => ($cells[4] ?? '') === '' ? null : (string) $cells[4],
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
