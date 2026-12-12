<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Domain\Migration\MigrationException;
use App\Domain\Migration\Migrator;
use App\Enums\MigrationRunStatus;
use App\Enums\MigrationType;
use App\Models\MigrationRun;
use App\Models\User;
use Illuminate\Console\Command;

/**
 * Reprise des données de l'ancien système en ligne de commande (phase 10, D95), en
 * secours de la page « Import et sauvegarde » : par exemple dans le terminal de cPanel
 * pour un gros fichier. Mêmes règles que la page : simulation d'abord, import par
 * paquets, reprise sans double import, au nom d'un super admin (journal d'audit).
 *
 *   php artisan aviator:migrate vehicles vehicules.xlsx --user=sa@exemple.tn           simulation seule
 *   php artisan aviator:migrate vehicles vehicules.xlsx --user=sa@exemple.tn --import  import après simulation
 *   php artisan aviator:migrate --resume=12 --user=sa@exemple.tn                       reprise d'un import interrompu
 */
class MigrateDataCommand extends Command
{
    /** @var string */
    protected $signature = 'aviator:migrate
        {type? : vehicles, financings, active_contracts, deposits ou receivables}
        {file? : Fichier .xlsx ou .csv (séparateur ;) au format du modèle (docs/reprise/modeles_fichiers.md)}
        {--user= : Adresse e-mail du super admin au nom de qui la reprise est faite}
        {--import : Importer après la simulation (sinon, simulation seule)}
        {--resume= : Numéro d\'une reprise interrompue à reprendre}';

    /** @var string */
    protected $description = 'Reprend les données de l\'ancien système depuis Excel ou CSV : simulation, puis import par paquets (D95)';

    public function handle(Migrator $migrator): int
    {
        $user = User::query()->where('email', (string) $this->option('user'))->first();

        if (! Migrator::allowed($user)) {
            $this->components->error('Indiquez un super admin actif : --user=adresse@exemple.tn');

            return self::FAILURE;
        }

        try {
            $resume = $this->option('resume');

            if ($resume !== null) {
                $run = MigrationRun::query()->findOrFail((int) $resume);
            } else {
                $type = MigrationType::tryFrom((string) $this->argument('type'));
                $file = $this->argument('file');

                if ($type === null) {
                    $this->components->error('Type inconnu. Types, dans l\'ordre d\'import : '
                        .implode(', ', array_map(fn (MigrationType $t): string => $t->value, MigrationType::ordered())).'.');

                    return self::FAILURE;
                }

                if (! is_string($file) || $file === '') {
                    $this->components->error('Indiquez le fichier à reprendre, ou --resume=numéro.');

                    return self::FAILURE;
                }

                $run = $migrator->simulateFile($type, (string) realpath($file) ?: $file, $user);
                $this->summary($run, 'Simulation');

                if (! (bool) $this->option('import')) {
                    $this->components->info("Simulation n° {$run->id} : rien n'est écrit. Relancez avec --import pour importer.");

                    return self::SUCCESS;
                }
            }

            $run = $migrator->importAll($run, $user, function (int $done) use ($run): void {
                $this->line("  {$done} / {$run->total_rows} lignes traitées");
            });
        } catch (MigrationException $exception) {
            $this->components->error($exception->getMessage());

            return self::FAILURE;
        }

        $this->summary($run, 'Import');

        if ($run->status === MigrationRunStatus::Imported) {
            $this->components->info("Reprise n° {$run->id} terminée ; rapport téléchargeable par le super admin (Administration › Import et sauvegarde).");
        }

        return self::SUCCESS;
    }

    private function summary(MigrationRun $run, string $title): void
    {
        $imported = $run->status === MigrationRunStatus::Imported;

        $this->components->twoColumnDetail("<options=bold>{$title} « {$run->type->label()} » de {$run->original_name}</>");
        $this->components->twoColumnDetail('Lignes', (string) $run->total_rows);
        $this->components->twoColumnDetail($imported ? 'Importées' : 'Prêtes à importer', (string) $run->ready_count);
        $this->components->twoColumnDetail('Déjà présentes, ignorées', (string) $run->skipped_count);
        $this->components->twoColumnDetail('Lignes rejetées', (string) $run->rejected_count);
    }
}
