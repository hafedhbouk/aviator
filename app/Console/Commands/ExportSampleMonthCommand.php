<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Domain\AccountingExport\Actions\GenerateJournal;
use App\Domain\AccountingExport\ExportMonth;
use App\Domain\AccountingExport\JournalWriter;
use App\Enums\AccountingJournal;
use App\Enums\ExportFormat;
use App\Models\User;
use App\Support\Authorization\Role;
use App\Support\Files\PrivateFiles;
use Carbon\CarbonImmutable;
use Database\Seeders\Samples\AccountingMonthSample;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Storage;
use Throwable;

/**
 * Mois de test pour l'expert-comptable (phase 8, lot L11) : construit un mois comptable
 * FICTIF complet (AccountingMonthSample) dans une transaction, écrit les cinq journaux
 * consolidés en XLSX et en CSV dans un dossier, puis annule la transaction. La base de
 * développement n'est pas modifiée (seuls des compteurs de numérotation à 0 peuvent être
 * créés, sans consommer de numéro) ; les PDF des factures sont écrits dans un disque
 * temporaire, supprimé à la fin.
 *
 *     php artisan aviator:exports:sample-month 2027-01
 *
 * Le mois doit suivre les factures déjà présentes sur le poste (numérotation chronologique)
 * et l'entrée en vigueur du référentiel fiscal : par défaut, le mois prochain.
 *
 * Poste local uniquement (APP_ENV=local) : jamais en recette ni en production.
 */
class ExportSampleMonthCommand extends Command
{
    protected $signature = 'aviator:exports:sample-month
        {month? : Mois à construire, AAAA-MM (par défaut : le mois prochain)}
        {--output= : Dossier de sortie (par défaut : storage/app/exports-cabinet/AAAA-MM)}';

    protected $description = 'Journaux comptables d\'un mois fictif complet, à transmettre au cabinet (poste local seulement)';

    public function handle(JournalWriter $writer): int
    {
        if (! app()->environment('local')) {
            $this->error('Mois de test refusé hors du poste local (APP_ENV=local).');

            return self::FAILURE;
        }

        $month = ExportMonth::of((string) ($this->argument('month') ?? CarbonImmutable::now()->addMonth()->format('Y-m')));
        $actor = User::role(Role::SuperAdmin->value)->orderBy('id')->first();

        if ($actor === null) {
            $this->error('Aucun super admin : lancez d\'abord php artisan aviator:create-super-admin.');

            return self::FAILURE;
        }

        $output = (string) ($this->option('output') ?: storage_path('app/exports-cabinet/'.$month->key()));
        File::ensureDirectoryExists($output);
        $scratch = storage_path('app/exports-cabinet/.tmp-'.bin2hex(random_bytes(4)));
        $disk = Storage::build(['driver' => 'local', 'root' => $scratch]);
        Storage::set(PrivateFiles::DISK, $disk);

        $connection = DB::connection();
        $connection->beginTransaction();

        try {
            (new AccountingMonthSample($actor))->build($month->from);
            CarbonImmutable::setTestNow($month->to->addDay()->setTime(9, 0));
            $written = [];

            foreach (AccountingJournal::cases() as $journal) {
                $source = GenerateJournal::source($journal);
                $rows = $source->rows($month, null);

                foreach (ExportFormat::cases() as $format) {
                    $name = GenerateJournal::fileName($journal, $month, null, 1).'.'.$format->value;
                    File::put($output.DIRECTORY_SEPARATOR.$name, $writer->render($source->columns(), $rows, $format, $month));
                    $written[] = [$name, count($rows)];
                }
            }
        } catch (Throwable $exception) {
            $this->error('Mois de test interrompu : '.$exception->getMessage());

            return self::FAILURE;
        } finally {
            $connection->rollBack();
            CarbonImmutable::setTestNow();
            File::deleteDirectory($scratch);
        }

        $this->table(['Fichier', 'Lignes'], $written);
        $this->info('Journaux écrits dans '.$output.' ; base de développement inchangée.');

        return self::SUCCESS;
    }
}
