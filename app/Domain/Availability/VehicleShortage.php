<?php

declare(strict_types=1);

namespace App\Domain\Availability;

use App\Models\Reservation;

/**
 * Réservation confirmée sans véhicule libre (lot C5a), avec les véhicules libres de sa catégorie
 * dans les autres agences, sur sa période, qui pourraient lui être transférés.
 */
final readonly class VehicleShortage
{
    /**
     * @param  list<array{vehicle_id: int, label: string, agency_id: int, agency_name: string, inspection_due: bool}>  $candidates
     */
    public function __construct(
        public Reservation $reservation,
        public array $candidates,
    ) {}
}
