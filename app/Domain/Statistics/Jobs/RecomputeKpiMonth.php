<?php

declare(strict_types=1);

namespace App\Domain\Statistics\Jobs;

use App\Domain\Statistics\MonthlyVehicleKpis;
use Carbon\CarbonImmutable;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;

/**
 * Recalcul d'un mois de l'agrégat (bouton « Recalculer », D79), traité par la file
 * `database` que vide le planificateur (D15). Un seul recalcul en attente par mois.
 */
final class RecomputeKpiMonth implements ShouldBeUnique, ShouldQueue
{
    use Dispatchable;
    use InteractsWithQueue;
    use Queueable;

    public int $tries = 2;

    /** @param string $month AAAA-MM-01 */
    public function __construct(public readonly string $month) {}

    public function uniqueId(): string
    {
        return $this->month;
    }

    public function handle(MonthlyVehicleKpis $kpis): void
    {
        $kpis->compute(CarbonImmutable::parse($this->month));
    }
}
