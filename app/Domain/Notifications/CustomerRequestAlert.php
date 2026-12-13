<?php

declare(strict_types=1);

namespace App\Domain\Notifications;

use App\Models\CustomerRequest;
use App\Models\User;
use App\Notifications\CustomerLinkRequestNotification;
use App\Notifications\CustomerRequestNotification;

/**
 * Prévient les utilisateurs actifs de l'agence d'une demande de l'espace client (D116) :
 * prolongation (agence du contrat), rattachement (agence de la fiche, L-02, D112).
 * Envoi après la validation de la transaction (file `database`).
 */
final class CustomerRequestAlert
{
    /** @return int nombre d'utilisateurs prévenus */
    public function requested(CustomerRequest $request): int
    {
        if ($request->contract_id === null) {
            return 0;
        }

        return $this->send($request->agency_id, new CustomerRequestNotification($request->contract_id));
    }

    /** @return int nombre d'utilisateurs prévenus */
    public function linkRequested(CustomerRequest $request): int
    {
        return $this->send($request->agency_id, new CustomerLinkRequestNotification);
    }

    private function send(int $agencyId, CustomerRequestNotification|CustomerLinkRequestNotification $notification): int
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
