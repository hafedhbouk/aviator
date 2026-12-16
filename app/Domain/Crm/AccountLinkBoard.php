<?php

declare(strict_types=1);

namespace App\Domain\Crm;

use App\Domain\CustomerPortal\Accounts\AccountLinks;
use App\Enums\CustomerRequestStatus;
use App\Enums\CustomerRequestType;
use App\Models\CustomerRequest;
use Illuminate\Database\Eloquent\Collection;

/**
 * Rattachements de comptes en ligne à vérifier (L-02, D112) : demandes ouvertes des agences
 * de l'utilisateur (AgencyScope, agence de la fiche). Montre ce qu'il faut pour vérifier
 * l'identité : nom et coordonnées saisis par le titulaire du compte, nom de la fiche
 * retrouvée et pièce comparée. Jamais le numéro saisi, qui n'est pas conservé.
 */
final class AccountLinkBoard
{
    public const LIMIT = 50;

    /**
     * @return Collection<int, CustomerRequest>
     */
    public function open(): Collection
    {
        return CustomerRequest::query()
            ->with(['account', 'customer', 'agency'])
            ->where('type', CustomerRequestType::Link->value)
            ->where('status', CustomerRequestStatus::Open->value)
            ->orderBy('id')
            ->limit(self::LIMIT)
            ->get();
    }

    public function count(): int
    {
        return CustomerRequest::query()
            ->where('type', CustomerRequestType::Link->value)
            ->where('status', CustomerRequestStatus::Open->value)
            ->count();
    }

    public static function matchedBy(CustomerRequest $request): string
    {
        return ($request->payload['matched_by'] ?? null) === AccountLinks::MATCHED_LICENSE
            ? 'numéro de permis d\'un conducteur de la fiche'
            : 'numéro de pièce d\'identité';
    }
}
