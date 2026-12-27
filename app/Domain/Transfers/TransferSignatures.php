<?php

declare(strict_types=1);

namespace App\Domain\Transfers;

use App\Enums\TransferDriverKind;
use App\Enums\TransferStatus;
use App\Models\Transfer;
use App\Models\TransferSignature;
use App\Models\User;
use App\Support\Authorization\Permission;

/**
 * Cases de signature d'un transfert (complément « Évolutions du parc », C5c) : l'agent et le
 * convoyeur, au départ (agence de départ) et à l'arrivée (agence d'arrivée), pendant le trajet.
 *
 * - Convoyeur prestataire (TODO(Q151)) : il signe avec son nom saisi ; si le paramètre isolé
 *   contractor_signs est faux, sa signature n'est pas demandée.
 * - Case manquante (TODO(Q152)) : signée, ou motif de l'absence noté ; la réception attend
 *   toutes les cases demandées si le paramètre isolé required est vrai.
 */
final class TransferSignatures
{
    public const LABELS = [
        TransferSignature::DEPARTURE.'.'.TransferSignature::AGENT => 'agent au départ',
        TransferSignature::DEPARTURE.'.'.TransferSignature::DRIVER => 'convoyeur au départ',
        TransferSignature::ARRIVAL.'.'.TransferSignature::AGENT => 'agent à l’arrivée',
        TransferSignature::ARRIVAL.'.'.TransferSignature::DRIVER => 'convoyeur à l’arrivée',
    ];

    /**
     * Cases demandées pour ce transfert, dans l'ordre : « stage.role ».
     *
     * @return list<string>
     */
    public static function slots(Transfer $transfer): array
    {
        $driverSigns = $transfer->driver_kind !== TransferDriverKind::Contractor || (bool) config('aviator.transfers.signatures.contractor_signs');

        return array_values(array_filter(
            array_keys(self::LABELS),
            fn (string $slot): bool => $driverSigns || ! str_ends_with($slot, '.'.TransferSignature::DRIVER),
        ));
    }

    /**
     * Cases demandées encore vides (ni signature, ni motif), en libellés.
     *
     * @return list<string>
     */
    public static function missing(Transfer $transfer): array
    {
        $done = $transfer->signatures()->get()
            ->filter(fn (TransferSignature $signature): bool => $signature->isComplete())
            ->map(fn (TransferSignature $signature): string => $signature->stage.'.'.$signature->role)
            ->all();

        return array_values(array_map(
            fn (string $slot): string => self::LABELS[$slot],
            array_diff(self::slots($transfer), $done),
        ));
    }

    /**
     * L'utilisateur peut-il signer ou noter l'absence de cette étape : pendant le trajet, agence
     * de départ pour le départ, agence d'arrivée pour l'arrivée, ou siège (fleet.manage).
     */
    public static function canRecord(User $actor, Transfer $transfer, string $stage): bool
    {
        if ($transfer->status !== TransferStatus::InTransit) {
            return false;
        }

        $agencyId = $stage === TransferSignature::DEPARTURE ? $transfer->from_agency_id : $transfer->to_agency_id;

        return $actor->can(Permission::FleetManage->value) || $actor->canActOnAgency($agencyId);
    }
}
