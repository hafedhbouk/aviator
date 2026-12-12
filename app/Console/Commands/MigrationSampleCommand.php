<?php

declare(strict_types=1);

namespace App\Console\Commands;

use Database\Seeders\Samples\MigrationRehearsalSample;
use Illuminate\Console\Command;
use RuntimeException;

/**
 * Jeu FICTIF de répétition de la reprise (phase 10, lot L5, D104) : écrit les six fichiers
 * aux modèles de docs/reprise/modeles_fichiers.md et attendus.json, à rapprocher ensuite par
 * aviator:migrate:reconcile --compare. Avec --setup, complète d'abord le paramétrage d'une
 * base vierge et crée le super admin de répétition (MigrationRehearsalSample::REHEARSAL_EMAIL).
 *
 *   php artisan aviator:migrate:sample storage/app/repetition --setup
 *
 * Poste local ou tests uniquement : jamais en recette ni en production, où la répétition se
 * fait avec les vrais fichiers de l'ancien système.
 */
class MigrationSampleCommand extends Command
{
    /** @var string */
    protected $signature = 'aviator:migrate:sample
        {directory : Dossier de sortie des fichiers}
        {--customers=1000 : Nombre de clients}
        {--vehicles=50 : Nombre de véhicules}
        {--contracts=30 : Nombre de contrats en cours (avec une caution chacun)}
        {--receivables=100 : Nombre de créances impayées}
        {--setup : Compléter d\'abord le paramétrage d\'une base vierge}';

    /** @var string */
    protected $description = 'Jeu fictif de répétition de la reprise des données (poste local seulement)';

    public function handle(): int
    {
        if (! app()->environment(['local', 'testing'])) {
            $this->components->error('Jeu de répétition refusé hors du poste local (APP_ENV=local).');

            return self::FAILURE;
        }

        try {
            $sample = new MigrationRehearsalSample(
                (int) $this->option('customers'),
                (int) $this->option('vehicles'),
                (int) $this->option('contracts'),
                (int) $this->option('receivables'),
            );

            if ((bool) $this->option('setup')) {
                $user = $sample->prepare();
                $this->components->info("Paramétrage complété ; super admin de répétition : {$user->email}");
            }

            $result = $sample->write((string) $this->argument('directory'));
        } catch (RuntimeException $exception) {
            $this->components->error($exception->getMessage());

            return self::FAILURE;
        }

        foreach ($result['files'] as $type => $path) {
            $this->line("{$type} : {$path}");
        }

        $this->components->info('Totaux attendus : '.$this->argument('directory').'/attendus.json');

        return self::SUCCESS;
    }
}
