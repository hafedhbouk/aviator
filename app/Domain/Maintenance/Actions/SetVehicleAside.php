<?php

declare(strict_types=1);

namespace App\Domain\Maintenance\Actions;

use App\Domain\Maintenance\Exceptions\MaintenanceException;
use App\Domain\Maintenance\ImmobilisationState;
use App\Enums\UnavailabilityReason;
use App\Enums\VehicleStatus;
use App\Models\User;
use App\Models\Vehicle;
use App\Models\VehicleUnavailability;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;

/**
 * Mise à l'écart manuelle d'un véhicule (G-07), par maintenance.manage : motif, notes ;
 * elle commence maintenant et dure jusqu'à sa levée. Le véhicule disponible ou réservé
 * passe « Indisponible » (les réservations touchées sont listées, jamais déplacées, D69) ;
 * un véhicule loué, en maintenance ou sorti du parc est refusé. La levée (end) le remet
 * « Disponible » si plus rien ne l'immobilise.
 */
final class SetVehicleAside
{
    public const MIN_NOTES_LENGTH = 5;

    public function __construct(private readonly ImmobilisationState $state) {}

    /**
     * @param  array<string, mixed>  $data  reason, notes
     */
    public function handle(Vehicle $vehicle, array $data, User $actor): VehicleUnavailability
    {
        if (! $actor->can('create', VehicleUnavailability::class) || ! $actor->can('view', $vehicle)) {
            throw MaintenanceException::notAllowed('mise à l\'écart du véhicule');
        }

        $values = Validator::make($data, [
            'reason' => ['required', Rule::enum(UnavailabilityReason::class)],
            'notes' => ['required', 'string', 'min:'.self::MIN_NOTES_LENGTH, 'max:2000'],
        ], [], ['reason' => 'motif', 'notes' => 'précisions'])->validate();

        return DB::transaction(function () use ($vehicle, $values, $actor): VehicleUnavailability {
            $locked = Vehicle::query()->withoutGlobalScopes()->lockForUpdate()->findOrFail($vehicle->id);

            if (! in_array($locked->status, [VehicleStatus::Available, VehicleStatus::Reserved, VehicleStatus::Unavailable], true)) {
                throw MaintenanceException::asideNotPossible($locked->label(), $locked->status->label());
            }

            $aside = VehicleUnavailability::query()->create([
                'vehicle_id' => $locked->id,
                'agency_id' => $locked->current_agency_id,
                'reason' => UnavailabilityReason::from((string) $values['reason']),
                'starts_at' => CarbonImmutable::now(),
                'notes' => trim((string) $values['notes']),
                'created_by' => $actor->id,
            ]);

            $this->state->hold($locked, $aside, $actor, 'Mise à l\'écart : '.$aside->reason->label());

            return $aside;
        });
    }

    public function end(VehicleUnavailability $aside, User $actor): VehicleUnavailability
    {
        return DB::transaction(function () use ($aside, $actor): VehicleUnavailability {
            $locked = VehicleUnavailability::query()->withoutGlobalScopes()->lockForUpdate()->findOrFail($aside->id);

            if (! $actor->can('update', $locked)) {
                throw MaintenanceException::notAllowed('levée de la mise à l\'écart');
            }

            if ($locked->ends_at !== null) {
                throw MaintenanceException::asideAlreadyEnded();
            }

            $locked->fill(['ends_at' => CarbonImmutable::now()])->save();
            $vehicle = Vehicle::query()->withoutGlobalScopes()->lockForUpdate()->findOrFail($locked->vehicle_id);
            $this->state->release($vehicle, $actor, 'Fin de la mise à l\'écart : '.$locked->reason->label());
            $aside->setRawAttributes($locked->getAttributes(), true);

            return $locked;
        });
    }
}
