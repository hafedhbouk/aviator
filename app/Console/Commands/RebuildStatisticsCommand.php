<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Domain\Statistics\MonthlyVehicleKpis;
use Carbon\CarbonImmutable;
use Illuminate\Console\Command;

/**
 * Reconstruction de l'agrégat des statistiques (D79), dans le terminal (mise en service,
 * contrôle après une reprise) :
 *
 *     php artisan aviator:stats:rebuild                 tous les mois depuis la plus ancienne acquisition (60 au plus)
 *     php artisan aviator:stats:rebuild --month=2027-03 un seul mois
 *
 * Idempotente : relancée, elle réécrit les mêmes valeurs depuis les documents.
 */
class RebuildStatisticsCommand extends Command
{
    protected $signature = 'aviator:stats:rebuild
        {--month= : Un seul mois, au format AAAA-MM}
        {--max-months=60 : Nombre maximal de mois reconstruits}';

    protected $description = 'Recalcule l\'agrégat mensuel des statistiques par véhicule';

    public function handle(MonthlyVehicleKpis $kpis): int
    {
        $month = $this->option('month');

        if (is_string($month) && $month !== '') {
            if (preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', $month) !== 1) {
                $this->error('Mois attendu au format AAAA-MM (exemple : 2027-03).');

                return self::INVALID;
            }

            $rows = $kpis->compute(CarbonImmutable::parse($month.'-01'));
            $this->info("Mois {$month} recalculé : {$rows} véhicule(s).");

            return self::SUCCESS;
        }

        $months = $kpis->rebuild(max(1, (int) $this->option('max-months')));
        $this->info("Agrégat reconstruit : {$months} mois.");

        return self::SUCCESS;
    }
}
