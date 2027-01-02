<?php

use App\Support\Files\SpreadsheetWriters;
use App\Support\Import\SpreadsheetFile;
use App\Support\Import\SpreadsheetFileException;
use OpenSpout\Common\Entity\Row;
use OpenSpout\Writer\XLSX\Writer;

/*
 * Garde-fou des fichiers importés (D148) : taille du fichier, puis taille d'un fichier Excel
 * une fois décompressé, contrôlées avant toute lecture par openspout (avis
 * GHSA-84qc-g7hh-cwgg, corrigé en openspout 4.33.3 ; contrôle gardé).
 */

beforeEach(function () {
    $this->dir = storage_path('framework/testing/spreadsheet-size-'.uniqid());
    mkdir($this->dir, 0777, true);
});

afterEach(function () {
    foreach (glob($this->dir.'/*') ?: [] as $file) {
        @unlink($file);
    }
    @rmdir($this->dir);
});

function sizeOpen(string $path, string $extension): SpreadsheetFile
{
    return SpreadsheetFile::open($path, $extension, ['name' => ['nom']], ['name'], 100, 'aucune ligne');
}

it('lit un fichier Excel ordinaire', function () {
    $path = $this->dir.'/clients.xlsx';
    $writer = new Writer;
    $writer->openToFile($path);
    $writer->addRow(Row::fromValues(['Nom']));
    $writer->addRow(Row::fromValues(['Amel Trabelsi']));
    SpreadsheetWriters::close($writer);

    expect(sizeOpen($path, 'xlsx')->rowCount)->toBe(1);
});

it('refuse un fichier plus lourd que la limite, avant de le lire', function () {
    config(['aviator.import.max_file_kb' => 1]);
    $path = $this->dir.'/clients.csv';
    file_put_contents($path, "Nom\n".str_repeat("Amel Trabelsi\n", 200));

    expect(fn () => sizeOpen($path, 'csv'))->toThrow(SpreadsheetFileException::class, 'fichier trop volumineux : 0 Mo au plus');
});

it('refuse un fichier Excel qui gonfle une fois décompressé', function () {
    config(['aviator.import.max_xlsx_uncompressed_mb' => 1]);
    $path = $this->dir.'/piege.xlsx';
    $zip = new ZipArchive;
    $zip->open($path, ZipArchive::CREATE);
    $zip->addFromString('xl/worksheets/sheet1.xml', str_repeat(' ', 2 * 1024 * 1024));
    $zip->close();

    expect(filesize($path))->toBeLessThan(20 * 1024)
        ->and(fn () => sizeOpen($path, 'xlsx'))->toThrow(SpreadsheetFileException::class, 'trop volumineux une fois décompressé');
});

it('refuse un faux fichier Excel', function () {
    $path = $this->dir.'/faux.xlsx';
    file_put_contents($path, 'pas une archive');

    expect(fn () => sizeOpen($path, 'xlsx'))->toThrow(SpreadsheetFileException::class, 'fichier illisible');
});
