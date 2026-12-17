<?php

declare(strict_types=1);

namespace App\Domain\Notifications;

use App\Models\CustomerMessage;
use App\Models\CustomerRequest;
use App\Models\Reservation;
use App\Models\SiteMessage;
use App\Models\User;
use App\Notifications\AviatorNotification;
use App\Notifications\CustomerLinkRequestNotification;
use App\Notifications\CustomerRequestNotification;
use App\Notifications\OnlineMessageNotification;
use App\Notifications\OnlineReservationChangedNotification;
use App\Notifications\ReservationChangeRequestNotification;
use App\Notifications\SiteMessageNotification;

/**
 * Prévient les utilisateurs actifs de l'agence d'une demande de l'espace client (D116) :
 * prolongation (agence du contrat), rattachement (agence de la fiche, L-02, D112),
 * modification ou annulation d'une réservation (agence de départ, L-11) : demandée après le
 * délai, ou faite directement dans le délai (pour information) ; message ou réclamation
 * écrit dans l'espace client (agence du fil, L-18) ; message d'un visiteur du site public
 * (agence choisie, D128).
 * Envoi après la validation de la transaction (file `database`).
 */
final class CustomerRequestAlert
{
    /** @return int nombre d'utilisateurs prévenus */
    public function requested(CustomerRequest $request): int
    {
        return match (true) {
            $request->contract_id !== null => $this->send($request->agency_id, new CustomerRequestNotification($request->contract_id)),
            $request->reservation_id !== null => $this->send($request->agency_id, new ReservationChangeRequestNotification($request->reservation_id)),
            default => 0,
        };
    }

    /** @return int nombre d'utilisateurs prévenus */
    public function linkRequested(CustomerRequest $request): int
    {
        return $this->send($request->agency_id, new CustomerLinkRequestNotification);
    }

    /** @return int nombre d'utilisateurs prévenus */
    public function reservationChanged(Reservation $reservation): int
    {
        return $this->send($reservation->agency_id, new OnlineReservationChangedNotification($reservation->id));
    }

    /** @return int nombre d'utilisateurs prévenus */
    public function messageReceived(CustomerMessage $message): int
    {
        return $this->send($message->agency_id, new OnlineMessageNotification);
    }

    /** @return int nombre d'utilisateurs prévenus */
    public function siteMessageReceived(SiteMessage $message): int
    {
        return $this->send($message->agency_id, new SiteMessageNotification);
    }

    private function send(int $agencyId, AviatorNotification $notification): int
    {
        $sent = 0;

        foreach (User::query()->where('is_active', true)->orderBy('id')->get() as $user) {
            if ($user->canActOnAgency($agencyId)) {
                $user->notify($notification);
                $sent++;
            }
        }

        return $sent;
    }
}
