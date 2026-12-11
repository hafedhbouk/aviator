<?php

declare(strict_types=1);

namespace App\Policies;

use App\Models\LegacyReceivable;
use App\Models\User;

/**
 * Créances reprises (phase 10, D100) : mêmes droits qu'une facture impayée (RG-13) ; voir,
 * encaisser et relancer celles des agences où le profil agit. Aucune création ni
 * modification à la main : elles viennent de la reprise (D95, super admin).
 */
class LegacyReceivablePolicy
{
    public function viewAny(User $actor): bool
    {
        return $actor->canActOnAllAgencies() || $actor->authorizedAgencyIds() !== [];
    }

    public function view(User $actor, LegacyReceivable $receivable): bool
    {
        return $actor->canActOnAgency($receivable->agency_id);
    }

    public function collect(User $actor, LegacyReceivable $receivable): bool
    {
        return $this->view($actor, $receivable);
    }

    public function remind(User $actor, LegacyReceivable $receivable): bool
    {
        return $this->view($actor, $receivable);
    }

    public function create(User $actor): bool
    {
        return false;
    }

    public function update(User $actor, LegacyReceivable $receivable): bool
    {
        return false;
    }

    public function delete(User $actor, LegacyReceivable $receivable): bool
    {
        return false;
    }
}
