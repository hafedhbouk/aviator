<?php

declare(strict_types=1);

namespace App\Domain\Transfers\Actions;

use App\Domain\Transfers\Exceptions\TransferException;
use App\Domain\Transfers\TransferDamages;
use App\Enums\DamageSeverity;
use App\Enums\VehicleZone;
use App\Models\Transfer;
use App\Models\TransferDamage;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;

/**
 * Ajoute ou retire un dommage d'un transfert (complément « Évolutions du parc », C5d, Q153,
 * Q154) : zone, description, gravité, sans position sur le schéma. Droits revérifiés sur le
 * transfert verrouillé (TransferDamages::canRecord) : pendant le trajet, par l'agence de
 * l'étape ou le siège ; l'état de départ ne change plus après la signature de l'agent au départ.
 * Un dommage repris du dernier état des lieux ne se retire pas.
 */
final class RecordTransferDamage
{
    /**
     * @param  array<string, mixed>  $data  zone, description, severity
     */
    public function add(Transfer $transfer, string $stage, array $data, User $actor): TransferDamage
    {
        $values = Validator::make($data, [
            'zone' => ['required', Rule::enum(VehicleZone::class)],
            'description' => ['required', 'string', 'min:3', 'max:255'],
            'severity' => ['required', Rule::enum(DamageSeverity::class)],
        ], [], ['zone' => 'zone', 'description' => 'description', 'severity' => 'gravité'])->validate();

        return DB::transaction(function () use ($transfer, $stage, $values, $actor): TransferDamage {
            $locked = $this->lockedTransfer($transfer->id, $stage, $actor);

            return TransferDamage::query()->create([
                'transfer_id' => $locked->id,
                'stage' => $stage,
                'zone' => $values['zone'],
                'description' => trim((string) $values['description']),
                'severity' => $values['severity'],
                'is_new' => true,
                'recorded_by' => $actor->id,
            ]);
        });
    }

    public function remove(TransferDamage $damage, User $actor): void
    {
        DB::transaction(function () use ($damage, $actor): void {
            $this->lockedTransfer($damage->transfer_id, $damage->stage, $actor);

            if (! $damage->is_new) {
                throw TransferException::carriedDamage();
            }

            $damage->delete();
        });
    }

    private function lockedTransfer(int $transferId, string $stage, User $actor): Transfer
    {
        $locked = Transfer::query()->lockForUpdate()->findOrFail($transferId);

        if (! TransferDamages::canRecord($actor, $locked, $stage)) {
            throw TransferException::notAllowed('les dommages de cette étape du transfert');
        }

        return $locked;
    }
}
