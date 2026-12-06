<?php

declare(strict_types=1);

namespace App\Domain\Maintenance\Actions;

use App\Domain\Maintenance\Exceptions\MaintenanceException;
use App\Domain\Maintenance\MaintenanceVehicleState;
use App\Domain\Maintenance\PlannedOrder;
use App\Enums\MaintenanceOrderStatus;
use App\Enums\MaintenanceType;
use App\Models\MaintenanceOrder;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * Modifie une intervention non close (G-02, D69) : type, fournisseur, description, dates.
 * Une intervention en cours garde son début réel ; sa fin prévue se prolonge avec un motif
 * (journal d'audit `maintenance_rescheduled`, avec l'ancienne et la nouvelle fin). L'occupation
 * suit ; les réservations chevauchées sont renvoyées.
 */
final class RescheduleMaintenanceOrder
{
    public const MIN_REASON_LENGTH = 5;

    public function __construct(private readonly MaintenanceVehicleState $state) {}

    /**
     * @param  array<string, mixed>  $data  type, supplier_id, planned_start_at, planned_end_at, description
     */
    public function handle(MaintenanceOrder $order, array $data, User $actor, ?string $reason = null): PlannedOrder
    {
        if (! $actor->can('update', $order)) {
            throw MaintenanceException::notAllowed('modification de l\'intervention');
        }

        return DB::transaction(function () use ($order, $data, $actor, $reason): PlannedOrder {
            // Statut relu sous verrou : une intervention démarrée entre-temps garde son début réel.
            $locked = MaintenanceOrder::query()->withoutGlobalScopes()->lockForUpdate()->findOrFail($order->id);

            if (! $actor->can('update', $locked)) {
                throw MaintenanceException::invalidStatus($locked->status->label(), 'modification');
            }

            $inProgress = $locked->status === MaintenanceOrderStatus::InProgress;
            $data['planned_start_at'] = $inProgress ? $locked->planned_start_at->toDateTimeString() : ($data['planned_start_at'] ?? null);
            $values = PlanMaintenanceOrder::validate($data, withVehicle: false);

            if ($locked->maintenance_plan_id !== null && $values['type'] !== MaintenanceType::Preventive) {
                throw MaintenanceException::planNeedsPreventive();
            }

            $previousEnd = $locked->planned_end_at;
            $extended = $inProgress && ! $values['planned_end_at']->equalTo($previousEnd);

            if ($extended) {
                $reason = trim((string) $reason);

                if (mb_strlen($reason) < self::MIN_REASON_LENGTH) {
                    throw MaintenanceException::reasonRequired(self::MIN_REASON_LENGTH);
                }

                // La fin prévue suit le début réel de l'intervention, pas son début prévu.
                if ($locked->started_at !== null && ! $values['planned_end_at']->greaterThan($locked->started_at)) {
                    throw MaintenanceException::invalidPeriod();
                }
            }

            $locked->fill([
                'type' => $values['type'],
                'supplier_id' => $values['supplier_id'],
                'planned_start_at' => $values['planned_start_at'],
                'planned_end_at' => $values['planned_end_at'],
                'description' => $values['description'],
            ])->save();

            if ($extended) {
                activity('audit')
                    ->causedBy($actor)
                    ->performedOn($locked)
                    ->event('maintenance_rescheduled')
                    ->withProperties([
                        'reason' => $reason,
                        'planned_end_at' => ['old' => $previousEnd->toDateTimeString(), 'new' => $values['planned_end_at']->toDateTimeString()],
                    ])
                    ->log("Fin prévue de l'intervention {$locked->number} modifiée");
            }

            $order->setRawAttributes($locked->getAttributes(), true);

            return new PlannedOrder($locked, $this->state->occupy($locked));
        });
    }
}
