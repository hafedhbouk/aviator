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
use Carbon\CarbonImmutable;

/**
 * Réservations touchées par une intervention (BO-Intervention, « Effet sur les
 * réservations », D69) : réservations confirmées de ce véhicule dont l'occupation
 * chevauche l'intervention, avec les véhicules que le service de disponibilité propose
 * pour la réaffectation (même agence de départ, même catégorie). Rien n'est déplacé ici :
 * la réaffectation passe par AssignVehicle, avec ses propres contrôles.
 */
final class AffectedReservations
{
    private const HORIZON_YEARS = 2;

    public function __construct(private readonly AvailabilityQuery $availability) {}

    /**
     * @return list<array{reservation: Reservation, candidates: list<array{vehicle_id: int, label: string}>}>
     */
    public function for(MaintenanceOrder $order): array
    {
        if (in_array($order->status, [MaintenanceOrderStatus::Done, MaintenanceOrderStatus::Cancelled], true)) {
            return [];
        }

        return $this->during($order->vehicle_id, $order->started_at ?? $order->planned_start_at, $order->planned_end_at);
    }

    /**
     * Réservations confirmées du véhicule à partir de maintenant, pour un sinistre ou une
     * mise à l'écart sans fin prévue (le véhicule « Indisponible » n'est plus proposé).
     *
     * @return list<array{reservation: Reservation, candidates: list<array{vehicle_id: int, label: string}>}>
     */
    public function fromNow(int $vehicleId): array
    {
        $now = CarbonImmutable::now();

        return $this->during($vehicleId, $now, $now->addYears(self::HORIZON_YEARS));
    }

    /**
     * @return list<array{reservation: Reservation, candidates: list<array{vehicle_id: int, label: string}>}>
     */
    private function during(int $vehicleId, CarbonImmutable $start, CarbonImmutable $end): array
    {
        $reservationIds = BlockRegistry::overlapping($vehicleId, $start, $end)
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
                    array_filter($candidates, fn (array $vehicle): bool => $vehicle['vehicle_id'] !== $vehicleId && $vehicle['missing_documents'] === []),
                )),
            ];
        }

        return $affected;
    }
}
