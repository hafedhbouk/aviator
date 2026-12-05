<?php

declare(strict_types=1);

namespace App\Domain\Maintenance;

use App\Enums\IncidentStatus;
use App\Enums\MaintenanceOrderStatus;
use App\Enums\MaintenanceType;
use App\Models\Incident;
use App\Models\MaintenanceOrder;
use App\Models\MaintenancePlan;
use App\Models\Vehicle;
use Brick\Math\BigDecimal;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;

/**
 * Lecture de la page « Maintenance et sinistres » (BO-Maintenance, G-01, G-02, G-06,
 * G-07, I-15), dans la portée de l'utilisateur : véhicules qu'il voit (AgencyScope),
 * interventions et sinistres de ses agences (RG-13). Aucune écriture.
 */
final class MaintenanceOverview
{
    public const KINDS = ['all', 'repair', 'maintenance', 'incident'];

    public const OPERATIONS_LIMIT = 30;

    public function __construct(
        private readonly Immobilisations $immobilisations,
        private readonly PreventiveSchedule $schedule,
    ) {}

    /**
     * Véhicules visibles (non sortis du parc compris : leur historique compte).
     *
     * @return array<int, Vehicle>
     */
    public function vehicles(): array
    {
        return Vehicle::query()->with(['category', 'currentAgency'])->get()->keyBy('id')->all();
    }

    /**
     * Véhicules immobilisés aujourd'hui, avec l'intervention en cours éventuelle
     * (retour prévu), triés du plus ancien au plus récent.
     *
     * @param  array<int, Vehicle>  $vehicles
     * @return list<array{period: ImmobilisationPeriod, vehicle: Vehicle, order: MaintenanceOrder|null}>
     */
    public function immobilised(array $vehicles): array
    {
        if ($vehicles === []) {
            return [];
        }

        $periods = array_filter(
            $this->immobilisations->between(CarbonImmutable::now()->subYears(10), CarbonImmutable::now(), array_keys($vehicles)),
            fn (ImmobilisationPeriod $period): bool => $period->endsAt === null && isset($vehicles[$period->vehicleId])
                && $vehicles[$period->vehicleId]->status === $period->status,
        );

        $orders = MaintenanceOrder::query()->withoutGlobalScopes()->with('supplier')
            ->whereIn('vehicle_id', array_map(fn (ImmobilisationPeriod $period): int => $period->vehicleId, $periods))
            ->where('status', MaintenanceOrderStatus::InProgress->value)
            ->get()->keyBy('vehicle_id');

        usort($periods, fn (ImmobilisationPeriod $a, ImmobilisationPeriod $b): int => $a->startsAt <=> $b->startsAt);

        return array_map(fn (ImmobilisationPeriod $period): array => [
            'period' => $period,
            'vehicle' => $vehicles[$period->vehicleId],
            'order' => $orders->get($period->vehicleId),
        ], $periods);
    }

    /**
     * Jours d'immobilisation cumulés sur le mois en cours (tuile, I-15).
     *
     * @param  array<int, Vehicle>  $vehicles
     */
    public function daysThisMonth(array $vehicles): string
    {
        if ($vehicles === []) {
            return '0';
        }

        $now = CarbonImmutable::now((string) config('app.timezone'));
        $total = BigDecimal::zero();

        foreach ($this->immobilisations->between($now->startOfMonth(), $now, array_keys($vehicles)) as $period) {
            $total = $total->plus($period->days);
        }

        return (string) $total;
    }

    /**
     * Entretiens préventifs actifs : en retard d'abord, puis du plus avancé au moins avancé.
     *
     * @param  array<int, Vehicle>  $vehicles
     * @return list<PreventiveDue>
     */
    public function plans(array $vehicles, CarbonImmutable $today): array
    {
        if ($vehicles === []) {
            return [];
        }

        $dues = MaintenancePlan::query()
            ->whereIn('vehicle_id', array_keys($vehicles))
            ->where('active', true)
            ->get()
            ->map(fn (MaintenancePlan $plan): PreventiveDue => $this->schedule->for($plan, $vehicles[$plan->vehicle_id], $today))
            ->all();

        usort($dues, fn (PreventiveDue $a, PreventiveDue $b): int => [$b->isOverdue(), $b->progressPercent($today)] <=> [$a->isOverdue(), $a->progressPercent($today)]);

        return $dues;
    }

    /**
     * Interventions et sinistres récents, filtrés par pastille : réparations (réparation,
     * contrôle), entretiens (préventif), sinistres.
     *
     * @return list<MaintenanceOrder|Incident>
     */
    public function operations(string $kind): array
    {
        $kind = in_array($kind, self::KINDS, true) ? $kind : 'all';
        $items = [];

        if ($kind !== 'incident') {
            $types = match ($kind) {
                'repair' => [MaintenanceType::Repair->value, MaintenanceType::Inspection->value],
                'maintenance' => [MaintenanceType::Preventive->value],
                default => array_map(fn (MaintenanceType $type): string => $type->value, MaintenanceType::cases()),
            };

            $items = MaintenanceOrder::query()->with(['vehicle', 'supplier', 'agency', 'contract', 'plan'])
                ->whereIn('type', $types)
                ->latest('planned_start_at')->limit(self::OPERATIONS_LIMIT)
                ->get()->all();
        }

        if (in_array($kind, ['all', 'incident'], true)) {
            $items = [...$items, ...Incident::query()->with(['vehicle', 'insurer', 'agency'])
                ->latest('occurred_at')->limit(self::OPERATIONS_LIMIT)
                ->get()->all()];
        }

        usort($items, fn (Model $a, Model $b): int => self::dateOf($b) <=> self::dateOf($a));

        return array_slice($items, 0, self::OPERATIONS_LIMIT);
    }

    /**
     * Sinistres en attente (expertise ou indemnisation).
     */
    public function openIncidents(): int
    {
        return Incident::query()->whereIn('status', [IncidentStatus::Open->value, IncidentStatus::Assessed->value])->count();
    }

    public static function dateOf(Model $item): CarbonImmutable
    {
        return $item instanceof Incident
            ? $item->occurred_at
            : ($item instanceof MaintenanceOrder ? ($item->started_at ?? $item->planned_start_at) : CarbonImmutable::now());
    }
}
