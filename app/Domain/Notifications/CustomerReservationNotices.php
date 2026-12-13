<?php

declare(strict_types=1);

namespace App\Domain\Notifications;

use App\Domain\Availability\Actions\SaveReservation;
use App\Models\CustomerAccount;
use App\Models\Reservation;
use App\Notifications\Client\ReservationUpdateNotification;

/**
 * Prévient le titulaire d'une réservation en ligne de sa suite (D114, D120) : reçue,
 * confirmée, refusée, expirée. Réservation du comptoir ou fiche sans compte : rien.
 */
final class CustomerReservationNotices
{
    /** @return int nombre de comptes prévenus */
    public function notify(Reservation $reservation, string $event): int
    {
        if ($reservation->channel !== SaveReservation::CHANNEL_ONLINE) {
            return 0;
        }

        $accounts = CustomerAccount::query()->where('customer_id', $reservation->customer_id)->get();

        foreach ($accounts as $account) {
            $account->notify(new ReservationUpdateNotification($event, $reservation->number));
        }

        return $accounts->count();
    }
}
