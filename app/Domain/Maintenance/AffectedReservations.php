<?php

declare(strict_types=1);

namespace App\Domain\Maintenance;

use App\Domain\Availability\AvailabilityQuery;
use App\Domain\Availability\BlockRegistry;
use App\Domain\Availability\Period;
use App\Enums\MaintenanceOrderStatus;
use App\Enums\ReservationStatus;
use App\Models\MaintenanceOrder;
use App\Models\Reservation;

/**
 * Réservations touchées par une intervention (BO-Intervention, « Effet sur les
 * réservations », D69) : réservations confirmées de ce véhicule dont l'occupation
 * chevauche l'intervention, avec les véhicules que le service de disponibilité propose
 * pour la réaffectation (même agence de départ, même catégorie). Rien n'est déplacé ici :
 * la réaffectation passe par AssignVehicle, avec ses propres contrôles.
 */
final class AffectedReservations
{
    public function __construct(private readonly AvailabilityQuery $availability) {}

    /**
     * @return list<array{reservation: Reservation, candidates: list<array{vehicle_id: int, label: string}>}>
     */
    public function for(MaintenanceOrder $order): array
    {
        if (in_array($order->status, [MaintenanceOrderStatus::Done, MaintenanceOrderStatus::Cancelled], true)) {
            return [];
        }

        $start = $order->started_at ?? $order->planned_start_at;
        $reservationIds = BlockRegistry::overlapping($order->vehicle_id, $start, $order->planned_end_at)
            ->where('source_type', (new Reservation)->getMorphClass())
            ->pluck('source_id')
            ->all();

        if ($reservationIds === []) {
            return [];
        }

        $reservations = Reservation::query()->withoutGlobalScopes()
            ->whereIn('id', $reservationIds)
            ->where('status', ReservationStatus::Confirmed->value)
            ->orderBy('starts_at')
            ->get();

        $affected = [];

        foreach ($reservations as $reservation) {
            $candidates = $this->availability->vehicles(
                $reservation->agency_id,
                $reservation->vehicle_category_id,
                new Period($reservation->starts_at, $reservation->ends_at),
            );

            $affected[] = [
                'reservation' => $reservation,
                'candidates' => array_values(array_map(
                    fn (array $vehicle): array => ['vehicle_id' => $vehicle['vehicle_id'], 'label' => $vehicle['label']],
                    array_filter($candidates, fn (array $vehicle): bool => $vehicle['vehicle_id'] !== $order->vehicle_id && $vehicle['missing_documents'] === []),
                )),
            ];
        }

        return $affected;
    }
}
