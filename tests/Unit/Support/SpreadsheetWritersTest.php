<?php

use App\Support\Files\SpreadsheetWriters;
use OpenSpout\Common\Entity\Row;
use OpenSpout\Reader\XLSX\Reader;
use OpenSpout\Writer\XLSX\Writer;

/*
 * Fermeture des tableurs OpenSpout : sous Windows, un fichier tout juste supprimé peut rester
 * « en cours de suppression » quelques millisecondes (antivirus, indexation) et la suppression
 * du dossier de travail échoue. Seul cet échec, dans le dossier temporaire du système, est
 * réessayé.
 *
 * Le blocage passager est simulé par un fichier laissé dans le dossier : la pause entre deux
 * essais le retire (fin du blocage) ou le laisse (blocage durable).
 */

/** Dossier non vide dans le dossier temporaire du système, et son fichier bloquant. */
function blockedTempFolder(): array
{
    $folder = sys_get_temp_dir().DIRECTORY_SEPARATOR.'aviator-test-'.bin2hex(random_bytes(6));
    mkdir($folder);
    $file = $folder.DIRECTORY_SEPARATOR.'sheet1.xml';
    file_put_contents($file, '<x/>');

    return [$folder, $file];
}

it('supprime le dossier au nouvel essai quand le blocage cesse, sans erreur', function () {
    [$folder, $file] = blockedTempFolder();
    $attempts = 0;

    SpreadsheetWriters::retryingTempFolderRemoval(
        fn () => rmdir($folder),
        function (string $pending, int $attempt) use ($folder, $file, &$attempts): void {
            expect($pending)->toBe($folder);
            $attempts = $attempt;

            if ($attempt === 3) {
                unlink($file);
            }
        },
    );

    expect(is_dir($folder))->toBeFalse()
        ->and($attempts)->toBe(3);
});

/** Lance l'opération sous le nouvel essai et renvoie l'erreur levée, ou null. */
function retryError(Closure $operation, Closure $pause): ?ErrorException
{
    try {
        SpreadsheetWriters::retryingTempFolderRemoval($operation, $pause);
    } catch (ErrorException $error) {
        return $error;
    }

    return null;
}

it('lève l\'erreur d\'origine quand le blocage dure, après un nombre limité d\'essais', function () {
    [$folder, $file] = blockedTempFolder();
    $attempts = 0;

    try {
        $error = retryError(fn () => rmdir($folder), function (string $pending, int $attempt) use (&$attempts): void {
            $attempts = $attempt;
        });

        expect($error?->getMessage())->toContain('Directory not empty')
            ->and($attempts)->toBe(SpreadsheetWriters::ATTEMPTS)
            ->and(is_dir($folder))->toBeTrue();
    } finally {
        unlink($file);
        rmdir($folder);
    }
});

it('ne réessaie rien hors du dossier temporaire du système', function () {
    $folder = storage_path('framework/testing/aviator-test-'.bin2hex(random_bytes(6)));
    mkdir($folder, 0777, true);
    file_put_contents($folder.'/a.txt', 'x');
    $paused = false;

    try {
        $error = retryError(fn () => rmdir($folder), function () use (&$paused): void {
            $paused = true;
        });

        expect($error?->getMessage())->toContain('Directory not empty')
            ->and($paused)->toBeFalse();
    } finally {
        unlink($folder.'/a.txt');
        rmdir($folder);
    }
});

it('laisse passer toute autre erreur sans essai, et rétablit le gestionnaire d\'erreurs', function () {
    $paused = false;
    $before = set_error_handler(fn () => false);
    restore_error_handler();

    $error = retryError(
        fn () => file_get_contents(sys_get_temp_dir().DIRECTORY_SEPARATOR.'aviator-absent-'.bin2hex(random_bytes(6))),
        function () use (&$paused): void {
            $paused = true;
        },
    );

    $after = set_error_handler(fn () => false);
    restore_error_handler();

    expect($error?->getMessage())->toContain('Failed to open stream')
        ->and($paused)->toBeFalse()
        ->and($after)->toBe($before);
});

it('ferme un vrai tableur : fichier complet, dossier de travail supprimé', function () {
    $path = (string) tempnam(sys_get_temp_dir(), 'swt');
    $before = glob(sys_get_temp_dir().DIRECTORY_SEPARATOR.'xlsx*', GLOB_ONLYDIR) ?: [];

    try {
        $writer = new Writer;
        $writer->openToFile($path);
        $writer->addRow(Row::fromValues(['Client', 'Montant']));
        $writer->addRow(Row::fromValues(['Ben Ali', '1250.500']));
        SpreadsheetWriters::close($writer);

        $reader = new Reader;
        $reader->open($path);
        $rows = [];
        foreach ($reader->getSheetIterator() as $sheet) {
            foreach ($sheet->getRowIterator() as $row) {
                $rows[] = $row->toArray();
            }
        }
        $reader->close();

        $after = glob(sys_get_temp_dir().DIRECTORY_SEPARATOR.'xlsx*', GLOB_ONLYDIR) ?: [];

        expect($rows)->toBe([['Client', 'Montant'], ['Ben Ali', '1250.500']])
            ->and(array_diff($after, $before))->toBe([]);
    } finally {
        @unlink($path);
    }
});

it('fait fermer chaque tableur produit par l\'application ou par les tests par SpreadsheetWriters', function () {
    $offenders = [];
    $files = new AppendIterator;
    $files->append(new RecursiveIteratorIterator(new RecursiveDirectoryIterator(app_path(), FilesystemIterator::SKIP_DOTS)));
    $files->append(new RecursiveIteratorIterator(new RecursiveDirectoryIterator(base_path('tests'), FilesystemIterator::SKIP_DOTS)));

    foreach ($files as $file) {
        $code = (string) file_get_contents($file->getPathname());

        if ($file->getPathname() === app_path('Support'.DIRECTORY_SEPARATOR.'Files'.DIRECTORY_SEPARATOR.'SpreadsheetWriters.php')
            || ! preg_match('/^use OpenSpout\\\\Writer\\\\/m', $code)) {
            continue;
        }

        if (preg_match('/\$writer->close\(\)/', $code) || ! str_contains($code, 'SpreadsheetWriters::close(')) {
            $offenders[] = str_replace(base_path().DIRECTORY_SEPARATOR, '', $file->getPathname());
        }
    }

    expect($offenders)->toBe([]);
});
