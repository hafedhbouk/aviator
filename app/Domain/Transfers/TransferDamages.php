<?php

declare(strict_types=1);

namespace App\Domain\Transfers;

use App\Enums\InspectionType;
use App\Enums\TransferStatus;
use App\Models\Contract;
use App\Models\Inspection;
use App\Models\Transfer;
use App\Models\TransferDamage;
use App\Models\TransferSignature;
use App\Models\User;
use App\Support\Authorization\Permission;

/**
 * Dommages d'un transfert (complément « Évolutions du parc », C5d), relevés sans schéma.
 *
 * - Départ (TODO(Q153)) : repris au départ du dernier état des lieux de retour validé du
 *   véhicule, si le paramètre isolé carry_from_last_inspection est vrai ; l'agence de départ
 *   (ou le siège) les confirme ou les complète pendant le trajet, jusqu'à ce que l'agent signe
 *   au départ : sa signature fige l'état de départ.
 * - Arrivée (TODO(Q154)) : l'agence d'arrivée (ou le siège) note les nouveaux dommages pendant
 *   le trajet, avant la réception ; ils sont signalés au siège à la réception.
 */
final class TransferDamages
{
    /**
     * L'utilisateur peut-il ajouter ou retirer un dommage de cette étape ?
     */
    public static function canRecord(User $actor, Transfer $transfer, string $stage): bool
    {
        if ($transfer->status !== TransferStatus::InTransit || ! in_array($stage, [TransferDamage::DEPARTURE, TransferDamage::ARRIVAL], true)) {
            return false;
        }

        if ($stage === TransferDamage::DEPARTURE && self::departureConfirmed($transfer)) {
            return false;
        }

        $agencyId = $stage === TransferDamage::DEPARTURE ? $transfer->from_agency_id : $transfer->to_agency_id;

        return $actor->can(Permission::FleetManage->value) || $actor->canActOnAgency($agencyId);
    }

    /**
     * État de départ figé : l'agent de départ a signé, ou son absence de signature est motivée.
     */
    public static function departureConfirmed(Transfer $transfer): bool
    {
        $signature = TransferSignature::query()->where('transfer_id', $transfer->id)
            ->where('stage', TransferSignature::DEPARTURE)->where('role', TransferSignature::AGENT)->first();

        return $signature !== null && $signature->isComplete();
    }

    /**
     * Reprend, au départ, les dommages du dernier état des lieux de retour validé du véhicule
     * (TODO(Q153)). Appelé par DepartTransfer, dans sa transaction.
     */
    public static function carry(Transfer $transfer, User $actor): int
    {
        if (! (bool) config('aviator.transfers.damages.carry_from_last_inspection')) {
            return 0;
        }

        $source = Inspection::query()
            ->where('type', InspectionType::Return->value)
            ->whereNotNull('validated_at')
            ->whereIn('contract_id', Contract::query()->withoutGlobalScopes()->where('vehicle_id', $transfer->vehicle_id)->select('id'))
            ->latest('validated_at')->latest('id')
            ->first();

        if ($source === null) {
            return 0;
        }

        foreach ($source->damages as $damage) {
            TransferDamage::query()->create([
                'transfer_id' => $transfer->id,
                'stage' => TransferDamage::DEPARTURE,
                'zone' => $damage->zone,
                'description' => $damage->description,
                'severity' => $damage->severity,
                'is_new' => false,
                'carried_from_id' => $damage->id,
                'recorded_by' => $actor->id,
            ]);
        }

        return $source->damages->count();
    }

    /**
     * Circonstances proposées pour un sinistre déclaré depuis le transfert (TODO(Q154)) : les
     * nouveaux dommages notés à l'arrivée.
     */
    public static function incidentDescription(Transfer $transfer): string
    {
        $lines = TransferDamage::query()->where('transfer_id', $transfer->id)->where('stage', TransferDamage::ARRIVAL)->orderBy('id')->get()
            ->map(fn (TransferDamage $damage): string => '- '.$damage->zone->label().' : '.$damage->description.' ('.$damage->severity->label().')')
            ->all();

        return "Dommages constatés à l'arrivée du transfert {$transfer->number} :\n".implode("\n", $lines);
    }

    /**
     * Nouveaux dommages notés à l'arrivée.
     */
    public static function newOnArrival(Transfer $transfer): int
    {
        return TransferDamage::query()->where('transfer_id', $transfer->id)->where('stage', TransferDamage::ARRIVAL)->count();
    }
}
