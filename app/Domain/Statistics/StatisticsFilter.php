<?php

declare(strict_types=1);

namespace App\Domain\Statistics;

use App\Enums\FinancingMode;
use App\Models\KpiMonthlyVehicle;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Builder;
use InvalidArgumentException;

/**
 * Filtres communs des statistiques (module I) : période en mois entiers (bornes incluses),
 * agence, catégorie, véhicule et mode de financement. La portée par agence de
 * l'utilisateur s'ajoute toujours, par AgencyScope, à la lecture de l'agrégat.
 */
final readonly class StatisticsFilter
{
    public CarbonImmutable $from;

    public CarbonImmutable $to;

    public function __construct(
        CarbonInterface $from,
        CarbonInterface $to,
        public ?int $agencyId = null,
        public ?int $categoryId = null,
        public ?int $vehicleId = null,
        public ?FinancingMode $financing = null,
    ) {
        $this->from = MonthlyVehicleKpis::monthStart($from);
        $this->to = MonthlyVehicleKpis::monthStart($to);

        if ($this->to->lessThan($this->from)) {
            throw new InvalidArgumentException('La fin de la période précède son début.');
        }
    }

    /** Les douze mois qui finissent par le mois de `$end` (par défaut le mois en cours). */
    public static function twelveMonths(?CarbonInterface $end = null, ?int $agencyId = null, ?int $categoryId = null, ?int $vehicleId = null, ?FinancingMode $financing = null): self
    {
        $last = MonthlyVehicleKpis::monthStart($end ?? CarbonImmutable::now());

        return new self($last->subMonthsNoOverflow(11), $last, $agencyId, $categoryId, $vehicleId, $financing);
    }

    /** Même filtre, sur la même période de l'année précédente (comparaison N-1). */
    public function previousYear(): self
    {
        return new self($this->from->subYearNoOverflow(), $this->to->subYearNoOverflow(), $this->agencyId, $this->categoryId, $this->vehicleId, $this->financing);
    }

    /** Même filtre, sur les douze mois qui finissent avec la période (I-09, I-10). */
    public function trailingTwelveMonths(): self
    {
        return self::twelveMonths($this->to, $this->agencyId, $this->categoryId, $this->vehicleId, $this->financing);
    }

    public function months(): int
    {
        return (int) $this->from->diffInMonths($this->to) + 1;
    }

    /**
     * Lignes de l'agrégat de la période, portée de l'utilisateur comprise.
     *
     * @return Builder<KpiMonthlyVehicle>
     */
    public function kpiQuery(): Builder
    {
        return KpiMonthlyVehicle::query()
            ->whereBetween('month', [$this->from->toDateString(), $this->to->toDateString()])
            ->when($this->agencyId !== null, fn (Builder $query) => $query->where('agency_id', $this->agencyId))
            ->when($this->categoryId !== null, fn (Builder $query) => $query->where('vehicle_category_id', $this->categoryId))
            ->when($this->vehicleId !== null, fn (Builder $query) => $query->where('vehicle_id', $this->vehicleId))
            ->when($this->financing !== null, fn (Builder $query) => $query->whereHas('vehicle', fn (Builder $vehicle) => $vehicle->withoutGlobalScopes()->where('financing_mode', $this->financing)));
    }
}
