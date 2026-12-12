<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Domain\Migration\Migrator;
use App\Domain\Migration\Reconciliation;
use App\Models\User;
use Illuminate\Console\Command;

/**
 * État de rapprochement de la reprise (phase 10, lot L5, D104), dans le terminal ; avec
 * --export, le classeur à faire signer par la direction est aussi écrit sur le disque privé
 * (même fichier que le bouton de la page « Import et sauvegarde »).
 *
 *   php artisan aviator:migrate:reconcile
 *   php artisan aviator:migrate:reconcile --export --user=sa@exemple.tn
 *   php artisan aviator:migrate:reconcile --compare=storage/app/repetition/attendus.json
 */
class ReconcileMigrationCommand extends Command
{
    /** @var string */
    protected $signature = 'aviator:migrate:reconcile
        {--export : Écrire aussi le classeur à faire signer (disque privé)}
        {--compare= : Fichier attendus.json d\'un jeu de répétition : échec au moindre écart}
        {--user= : Adresse e-mail du super admin, exigée avec --export}';

    /** @var string */
    protected $description = 'État de rapprochement de la reprise des données : véhicules, contrats en cours, cautions détenues, créances reprises (D104)';

    public function handle(Reconciliation $reconciliation): int
    {
        $totals = $reconciliation->totals();

        $this->table(['Section', 'Ligne', 'Nombre', 'Montant'], array_map(
            fn (array $line): array => [$line[0], $line[1], $line[2], $line[3]?->format() ?? ''],
            $reconciliation->lines($totals),
        ));

        $compare = $this->option('compare');

        if (is_string($compare) && $compare !== '') {
            if (! is_file($compare)) {
                $this->components->error("Fichier introuvable : {$compare}");

                return self::FAILURE;
            }

            $expected = json_decode((string) file_get_contents($compare), true, 512, JSON_THROW_ON_ERROR);
            $differences = $reconciliation->differences(is_array($expected) ? $expected : []);

            foreach ($differences as $difference) {
                $this->components->error($difference);
            }

            if ($differences !== []) {
                return self::FAILURE;
            }

            $this->components->info('Rapprochement égal aux totaux attendus.');
        }

        if (! (bool) $this->option('export')) {
            return self::SUCCESS;
        }

        $user = User::query()->where('email', (string) $this->option('user'))->first();

        if (! Migrator::allowed($user)) {
            $this->components->error('Indiquez un super admin actif : --user=adresse@exemple.tn');

            return self::FAILURE;
        }

        /** @var User $user */
        $file = $reconciliation->export($user);
        $this->components->info("État écrit : {$file['path']}");

        return self::SUCCESS;
    }
}
