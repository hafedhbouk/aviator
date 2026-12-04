<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Domain\Crm\Exceptions\CrmException;
use App\Domain\Crm\Import\CustomerImporter;
use App\Enums\CustomerImportStatus;
use App\Models\CustomerImport;
use App\Models\User;
use Illuminate\Console\Command;

/**
 * Import des clients existants en ligne de commande (K-06, D63), en secours de la page
 * « Import et sauvegarde » : par exemple dans le terminal de cPanel pour un gros
 * fichier. Mêmes règles que la page : simulation d'abord, import par paquets,
 * reprise sans double import, au nom d'un super admin (journal d'audit).
 *
 *   php artisan aviator:import-customers clients.xlsx --user=sa@exemple.tn          simulation seule
 *   php artisan aviator:import-customers clients.xlsx --user=sa@exemple.tn --import import après simulation
 *   php artisan aviator:import-customers --resume=12 --user=sa@exemple.tn            reprise d'un import interrompu
 */
class ImportCustomersCommand extends Command
{
    /** @var string */
    protected $signature = 'aviator:import-customers
        {file? : Fichier .xlsx ou .csv (séparateur ;) au format du modèle de colonnes}
        {--user= : Adresse e-mail du super admin au nom de qui l\'import est fait}
        {--import : Importer après la simulation (sinon, simulation seule)}
        {--resume= : Numéro d\'un import interrompu à reprendre}';

    /** @var string */
    protected $description = 'Importe les clients existants depuis Excel ou CSV : simulation, puis import par paquets (D63)';

    public function handle(CustomerImporter $importer): int
    {
        $user = User::query()->where('email', (string) $this->option('user'))->first();

        if (! CustomerImporter::allowed($user)) {
            $this->components->error('Indiquez un super admin actif : --user=adresse@exemple.tn');

            return self::FAILURE;
        }

        try {
            $resume = $this->option('resume');

            if ($resume !== null) {
                $import = CustomerImport::query()->findOrFail((int) $resume);
            } else {
                $file = $this->argument('file');

                if (! is_string($file) || $file === '') {
                    $this->components->error('Indiquez le fichier à importer, ou --resume=numéro.');

                    return self::FAILURE;
                }

                $import = $importer->simulateFile((string) realpath($file) ?: $file, $user);
                $this->summary($import, 'Simulation');

                if (! (bool) $this->option('import')) {
                    $this->components->info("Simulation n° {$import->id} : aucun client écrit. Relancez avec --import pour importer.");

                    return self::SUCCESS;
                }
            }

            $import = $importer->importAll($import, $user, function (int $done) use ($import): void {
                $this->line("  {$done} / {$import->total_rows} lignes traitées");
            });
        } catch (CrmException $exception) {
            $this->components->error($exception->getMessage());

            return self::FAILURE;
        }

        $this->summary($import, 'Import');

        if ($import->status === CustomerImportStatus::Imported) {
            $this->components->info("Import n° {$import->id} terminé ; rapport téléchargeable par le super admin (Administration › Import et sauvegarde).");
        }

        return self::SUCCESS;
    }

    private function summary(CustomerImport $import, string $title): void
    {
        $this->components->twoColumnDetail("<options=bold>{$title} de {$import->original_name}</>");
        $this->components->twoColumnDetail('Lignes', (string) $import->total_rows);
        $this->components->twoColumnDetail('Prêts à importer', (string) $import->readyCount());
        $this->components->twoColumnDetail('Sans pièce ni permis (à compléter)', (string) $import->incomplete_count);
        $this->components->twoColumnDetail('Doublons non importés', (string) $import->duplicate_count);
        $this->components->twoColumnDetail('Lignes rejetées', (string) $import->anomaly_count);
    }
}
