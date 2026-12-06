<?php

declare(strict_types=1);

namespace App\Domain\Maintenance;

use App\Domain\Fleet\DocumentStatusSync;
use App\Domain\Fleet\ReservedStatusSync;
use App\Domain\Fleet\VehicleStatusService;
use App\Enums\IncidentStatus;
use App\Enums\VehicleStatus;
use App\Models\Incident;
use App\Models\User;
use App\Models\Vehicle;
use App\Models\VehicleStatusLog;
use App\Models\VehicleUnavailability;
use Illuminate\Database\Eloquent\Model;

/**
 * Statut « Indisponible » porté par un sinistre ouvert ou une mise à l'écart manuelle
 * (G-06, G-07, D69) :
 *
 * - **hold** : véhicule disponible ou réservé → « Indisponible » (cause : le sinistre ou la
 *   mise à l'écart) ; loué → rien avant le retour du contrat (RegisterReturn) ; en
 *   maintenance ou déjà indisponible → rien ;
 * - **release** : le véhicule redevient « Disponible » s'il est indisponible pour un
 *   sinistre ou une mise à l'écart et qu'aucune autre cause n'est encore ouverte ; les
 *   documents sont ensuite contrôlés (DocumentStatusSync), puis le statut « Réservé »
 *   recalculé (ReservedStatusSync) ;
 * - un indisponible **pour ses documents** n'est jamais remis en service ici.
 */
final class ImmobilisationState
{
    public function __construct(
        private readonly VehicleStatusService $statuses,
        private readonly DocumentStatusSync $documents,
        private readonly ReservedStatusSync $reserved,
    ) {}

    /**
     * @return bool vrai si le véhicule est passé « Indisponible »
     */
    public function hold(Vehicle $vehicle, Model $cause, User $actor, string $reason): bool
    {
        if (! in_array($vehicle->status, [VehicleStatus::Available, VehicleStatus::Reserved], true)) {
            return false;
        }

        $this->statuses->transition($vehicle, VehicleStatus::Unavailable, cause: $cause, actor: $actor, reason: $reason);

        return true;
    }

    public function release(Vehicle $vehicle, User $actor, string $reason): void
    {
        $vehicle = Vehicle::query()->withoutGlobalScopes()->findOrFail($vehicle->id);

        if ($vehicle->status !== VehicleStatus::Unavailable || ! $this->heldByUs($vehicle) || self::openCause($vehicle->id) !== null) {
            return;
        }

        $this->statuses->transition($vehicle, VehicleStatus::Available, actor: $actor, reason: $reason);
        $this->documents->sync($vehicle->refresh(), $actor);
        // Départ proche : « Réservé » tout de suite, sans attendre la synchronisation horaire.
        $this->reserved->sync($vehicle);
    }

    /**
     * Sinistre encore ouvert (avant expertise) ou mise à l'écart non levée du véhicule.
     */
    public static function openCause(int $vehicleId): ?Model
    {
        return Incident::query()->withoutGlobalScopes()
            ->where('vehicle_id', $vehicleId)
            ->where('status', IncidentStatus::Open->value)
            ->oldest('occurred_at')
            ->first()
            ?? VehicleUnavailability::query()->withoutGlobalScopes()
                ->where('vehicle_id', $vehicleId)
                ->whereNull('ends_at')
                ->oldest('starts_at')
                ->first();
    }

    /**
     * Dernier passage à « Indisponible » causé par un sinistre ou une mise à l'écart.
     */
    private function heldByUs(Vehicle $vehicle): bool
    {
        $log = VehicleStatusLog::query()
            ->where('vehicle_id', $vehicle->id)
            ->where('to_status', VehicleStatus::Unavailable->value)
            ->latest('occurred_at')->latest('id')
            ->first();

        return $log !== null && in_array($log->cause_type, [(new Incident)->getMorphClass(), (new VehicleUnavailability)->getMorphClass()], true);
    }
}
