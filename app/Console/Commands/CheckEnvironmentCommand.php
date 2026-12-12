<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Support\Environment\CheckResult;
use App\Support\Environment\CheckStatus;
use App\Support\Environment\EnvironmentChecker;
use App\Support\Release\ReleaseInfo;
use Illuminate\Console\Command;

/**
 * Contrôle de l'environnement, en lecture seule, à lancer sur le poste, la recette
 * et la production (Q8, Q71). Code de retour non nul en cas d'erreur.
 *
 * Avec --go-live (phase 10, D103) : contrôle de mise en production, plus strict
 * (EnvironmentChecker::GO_LIVE_STRICT) et complété par GoLiveChecker ; à joindre à la
 * liste de contrôle docs/mise_en_production.md.
 */
class CheckEnvironmentCommand extends Command
{
    /** @var string */
    protected $signature = 'aviator:check-environment
        {--go-live : Contrôle de mise en production (D103) : plus strict, avec les contrôles de la base de production}';

    /** @var string */
    protected $description = 'Contrôle l\'environnement (PHP, MariaDB, cron, clés, HTTPS, droits, e-mail) sans rien modifier';

    public function handle(EnvironmentChecker $checker): int
    {
        $goLive = (bool) $this->option('go-live');
        $results = $checker->run($goLive);

        $this->components->info('Version installée : '.ReleaseInfo::current()->label());

        if ($goLive) {
            $this->components->info('Contrôle de mise en production (D103) : tout AVERTISSEMENT listé ci-dessous est à examiner, toute ERREUR bloque.');
        }

        $this->table(
            ['Statut', 'Contrôle', 'Constat', 'Action conseillée'],
            array_map(fn (CheckResult $r): array => [$r->status->value, $r->check, $r->finding, $r->advice], $results),
        );

        $count = fn (CheckStatus $status): int => count(array_filter($results, fn (CheckResult $r): bool => $r->status === $status));
        $errors = $count(CheckStatus::Error);
        $summary = sprintf('%d OK, %d avertissement(s), %d erreur(s).', $count(CheckStatus::Ok), $count(CheckStatus::Warning), $errors);

        if ($errors > 0) {
            $this->components->error($summary.($goLive
                ? ' Mise en production refusée : corrigez chaque erreur, puis relancez ce contrôle.'
                : ' Corrigez les erreurs avant de mettre l\'application en service.'));

            return self::FAILURE;
        }

        $this->components->info($summary);

        return self::SUCCESS;
    }
}
