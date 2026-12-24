<?php

declare(strict_types=1);

namespace App\Domain\Maintenance;

use App\Enums\ChargeNature;
use App\Enums\IncidentStatus;
use App\Enums\MaintenanceOrderStatus;
use App\Enums\VehicleStatus;
use App\Models\ContractCharge;
use App\Models\Incident;
use App\Models\MaintenanceOrder;
use App\Models\VehicleStatusLog;
use App\Support\Money\Money;
use Brick\Math\BigDecimal;
use Carbon\CarbonImmutable;

/**
 * Bilan d'un sinistre (avenant « Évolutions du parc », lot E5) : coût des réparations
 * (ordres rattachés, montants HT saisis, ordres annulés exclus ; à défaut, montant estimé
 * par l'expert), franchise facturée au client (frais « dommage » du dossier de dommage,
 * HT), indemnité de l'assureur, reste à charge et jours d'immobilisation dus au sinistre
 * et à ses réparations. Calcul de gestion, sans règle fiscale : aucun montant TTC.
 *
 * Reste à charge = réparations − indemnité − franchise ; provisoire tant que le sinistre
 * n'est ni indemnisé ni clos, ou qu'un ordre de réparation n'a pas de montant.
 */
final class IncidentBalance
{
    /**
     * @param  list<MaintenanceOrder>  $orders
     */
    public function __construct(
        public readonly Incident $incident,
        public readonly array $orders,
        public readonly ?Money $repairs,
        public readonly bool $repairsFromEstimate,
        public readonly int $ordersWithoutAmount,
        public readonly Money $deductible,
        public readonly ?Money $indemnity,
        public readonly ?Money $remaining,
        public readonly bool $provisional,
        public readonly string $immobilisedDays,
    ) {}

    public static function for(Incident $incident, ?CarbonImmutable $now = null): self
    {
        $now ??= CarbonImmutable::now();
        $orders = MaintenanceOrder::query()->withoutGlobalScopes()
            ->where('incident_id', $incident->id)
            ->where('status', '!=', MaintenanceOrderStatus::Cancelled->value)
            ->orderBy('planned_start_at')->orderBy('id')
            ->get()->all();

        $repairs = null;
        $withoutAmount = 0;

        foreach ($orders as $order) {
            if ($order->amount === null) {
                $withoutAmount++;

                continue;
            }

            $repairs = ($repairs ?? Money::zero())->plus($order->amount);
        }

        $fromEstimate = false;
        if ($repairs === null && $incident->estimated_amount !== null) {
            $repairs = $incident->estimated_amount;
            $fromEstimate = true;
        }

        $deductible = Money::zero();
        if ($incident->damage_file_id !== null) {
            foreach (ContractCharge::query()->where('damage_file_id', $incident->damage_file_id)->where('nature', ChargeNature::Damage->value)->get() as $charge) {
                $deductible = $deductible->plus($charge->amount);
            }
        }

        $indemnity = $incident->indemnified_amount;
        $remaining = $repairs?->minus($indemnity ?? Money::zero())->minus($deductible);
        $settled = in_array($incident->status, [IncidentStatus::Indemnified, IncidentStatus::Closed], true);

        return new self(
            incident: $incident,
            orders: $orders,
            repairs: $repairs,
            repairsFromEstimate: $fromEstimate,
            ordersWithoutAmount: $withoutAmount,
            deductible: $deductible,
            indemnity: $indemnity,
            remaining: $remaining,
            provisional: ! $settled || $fromEstimate || $withoutAmount > 0,
            immobilisedDays: self::immobilisedDays($incident, $orders, $now),
        );
    }

    /**
     * Jours où le véhicule était indisponible à cause du sinistre ou en réparation par un de
     * ses ordres, d'après l'historique des statuts (comme les statistiques d'immobilisation).
     *
     * @param  list<MaintenanceOrder>  $orders
     */
    private static function immobilisedDays(Incident $incident, array $orders, CarbonImmutable $now): string
    {
        $causes = [$incident->getMorphClass().'#'.$incident->id];
        foreach ($orders as $order) {
            $causes[] = $order->getMorphClass().'#'.$order->id;
        }

        $logs = VehicleStatusLog::query()
            ->where('vehicle_id', $incident->vehicle_id)
            ->where('occurred_at', '>=', $incident->occurred_at->subDay())
            ->orderBy('occurred_at')->orderBy('id')
            ->get()->values();

        $total = BigDecimal::zero();

        foreach ($logs as $index => $log) {
            if (! in_array($log->to_status, [VehicleStatus::Maintenance, VehicleStatus::Unavailable], true)
                || ! in_array($log->cause_type.'#'.$log->cause_id, $causes, true)) {
                continue;
            }

            $next = $index + 1 < $logs->count() ? $logs[$index + 1] : null;
            $endsAt = $next === null ? $now : $next->occurred_at;
            $total = $total->plus(Immobilisations::days($log->occurred_at, $endsAt));
        }

        return (string) $total;
    }
}
