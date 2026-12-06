<?php

declare(strict_types=1);

namespace App\Filament\Resources\MaintenanceOrders;

use App\Domain\Availability\Actions\AssignVehicle;
use App\Models\Reservation;
use App\Models\User;
use Filament\Notifications\Notification;

/**
 * Réaffectation d'une réservation touchée par une immobilisation (D69), depuis la fiche
 * d'une intervention ou d'un sinistre : AssignVehicle et ses contrôles, jamais d'office.
 */
trait ReassignsReservations
{
    public function reassign(int $reservationId, int $vehicleId): void
    {
        $reservation = Reservation::query()->find($reservationId);
        $actor = auth()->user();

        if ($reservation === null || ! $actor instanceof User) {
            return;
        }

        MaintenanceScreens::run(fn () => app(AssignVehicle::class)->handle($reservation, $vehicleId, $actor));
        Notification::make()->success()->title("Réservation {$reservation->number} réaffectée.")->send();
    }
}
