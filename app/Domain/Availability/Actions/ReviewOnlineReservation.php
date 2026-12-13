<?php

declare(strict_types=1);

namespace App\Domain\Availability\Actions;

use App\Domain\Availability\Exceptions\ReservationException;
use App\Domain\Notifications\CustomerReservationNotices;
use App\Enums\ReservationStatus;
use App\Models\Reservation;
use App\Models\User;
use App\Notifications\Client\ReservationUpdateNotification;

/**
 * Traitement par l'agence d'une demande de réservation en ligne en attente (D114, L-09),
 * depuis « Aujourd'hui » ou la fiche de la réservation :
 *
 * - confirmer : SaveReservation::confirmOnline (droits, fiche complète, liste noire,
 *   capacité sous verrou ; devis figé conservé) ;
 * - refuser : annulation motivée (CloseReservation::cancel), capacité libérée ; le motif
 *   reste au back-office, le client lit un texte générique (D115, RG-20).
 *
 * Le client est prévenu dans les deux cas.
 */
final class ReviewOnlineReservation
{
    public function __construct(
        private readonly SaveReservation $reservations,
        private readonly CloseReservation $close,
        private readonly CustomerReservationNotices $notices,
    ) {}

    public function confirm(Reservation $reservation, User $actor): Reservation
    {
        $confirmed = $this->reservations->confirmOnline($reservation, $actor);
        $this->notices->notify($confirmed, ReservationUpdateNotification::CONFIRMED);

        return $confirmed;
    }

    public function refuse(Reservation $reservation, string $reason, User $actor): Reservation
    {
        if ($reservation->status !== ReservationStatus::Pending || $reservation->channel !== SaveReservation::CHANNEL_ONLINE) {
            throw ReservationException::invalidStatus($reservation->status->label(), 'refus');
        }

        $refused = $this->close->cancel($reservation, $reason, $actor);
        $this->notices->notify($refused, ReservationUpdateNotification::REFUSED);

        return $refused;
    }
}
