<?php

declare(strict_types=1);

namespace App\Domain\Maintenance\Actions;

use App\Domain\Maintenance\Exceptions\MaintenanceException;
use App\Domain\Maintenance\PlannedOrder;
use App\Enums\IncidentStatus;
use App\Enums\MaintenanceType;
use App\Models\Incident;
use App\Models\User;
use App\Support\Sequences\SequenceAllocator;
use Illuminate\Support\Facades\DB;

/**
 * Ordre de réparation ouvert depuis un sinistre (avenant « Évolutions du parc », lot E5) :
 * même véhicule et même contrat que le sinistre, type « Réparation », rattaché au sinistre.
 * La planification, le blocage du planning et les réservations touchées sont ceux de
 * PlanMaintenanceOrder ; le devis ou la facture du garage se saisissent sur l'ordre.
 */
final class OpenIncidentRepair
{
    public function __construct(
        private readonly PlanMaintenanceOrder $plan,
        private readonly SequenceAllocator $sequences,
    ) {}

    /**
     * @param  array<string, mixed>  $data  supplier_id, planned_start_at, planned_end_at, description
     */
    public function handle(Incident $incident, array $data, User $actor): PlannedOrder
    {
        if ($incident->status === IncidentStatus::Closed || ! $actor->can('view', $incident)) {
            throw MaintenanceException::notAllowed('réparation de ce sinistre');
        }

        // Compteur créé avant la transaction (SequenceAllocator::prepare).
        $this->sequences->prepare(PlanMaintenanceOrder::sequence());

        return DB::transaction(function () use ($incident, $data, $actor): PlannedOrder {
            $planned = $this->plan->handle([
                ...$data,
                'vehicle_id' => $incident->vehicle_id,
                'type' => MaintenanceType::Repair->value,
                'maintenance_plan_id' => null,
            ], $actor, $incident->contract_id);

            $planned->order->forceFill(['incident_id' => $incident->id])->save();

            return $planned;
        });
    }
}
