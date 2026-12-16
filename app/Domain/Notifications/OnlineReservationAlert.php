<?php

declare(strict_types=1);

namespace App\Domain\Notifications;

use App\Models\Reservation;
use App\Models\User;
use App\Notifications\OnlineReservationNotification;

/**
 * Prévient les utilisateurs actifs de l'agence de départ d'une demande de réservation en
 * ligne en attente (D114). Envoi après la validation de la transaction (file `database`).
 */
final class OnlineReservationAlert
{
    /** @return int nombre d'utilisateurs prévenus */
    public function requested(Reservation $reservation): int
    {
        $sent = 0;

        foreach (User::query()->where('is_active', true)->orderBy('id')->get() as $user) {
            if ($user->canActOnAgency($reservation->agency_id)) {
                $user->notify(new OnlineReservationNotification($reservation->id));
                $sent++;
            }
        }

        return $sent;
    }
}
