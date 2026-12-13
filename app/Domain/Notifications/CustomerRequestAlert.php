<?php

declare(strict_types=1);

namespace App\Domain\Notifications;

use App\Models\CustomerRequest;
use App\Models\User;
use App\Notifications\CustomerRequestNotification;

/**
 * Prévient les utilisateurs actifs de l'agence d'une demande de l'espace client (D116).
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

        $sent = 0;

        foreach (User::query()->where('is_active', true)->orderBy('id')->get() as $user) {
            if ($user->canActOnAgency($request->agency_id)) {
                $user->notify(new CustomerRequestNotification($request->contract_id));
                $sent++;
            }
        }

        return $sent;
    }
}
