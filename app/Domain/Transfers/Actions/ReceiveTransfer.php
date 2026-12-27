<?php

declare(strict_types=1);

namespace App\Domain\Transfers\Actions;

use App\Domain\Availability\BlockRegistry;
use App\Domain\Fleet\Actions\RecordMileage;
use App\Domain\Transfers\Exceptions\TransferException;
use App\Domain\Transfers\TransferDamages;
use App\Domain\Transfers\TransferPhotos;
use App\Domain\Transfers\TransferSignatures;
use App\Enums\TransferStatus;
use App\Models\Transfer;
use App\Models\TransferPhoto;
use App\Models\User;
use App\Models\Vehicle;
use App\Notifications\TransferDamageNotification;
use App\Support\Authorization\Permission;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Validator;

/**
 * Réception d'un transfert (lot E7) par l'agence d'arrivée : kilométrage (relevé du
 * véhicule, jamais inférieur au départ) et carburant, photos. Le véhicule change d'agence
 * courante, son occupation « Transfert » est libérée ; l'écart entre le trajet relevé et la
 * distance prévue est enregistré (signalé au-delà de la tolérance réglée, Q138). Les
 * signatures du départ et de l'arrivée doivent être faites ou motivées (C5c, TODO(Q152)). Les
 * nouveaux dommages notés à l'arrivée sont signalés au siège (C5d, TODO(Q154)).
 */
final class ReceiveTransfer
{
    public function __construct(
        private readonly BlockRegistry $blocks,
        private readonly RecordMileage $mileage,
        private readonly TransferPhotos $photos,
    ) {}

    /**
     * @param  array<string, mixed>  $data  mileage, fuel_eighths, photos
     */
    public function handle(Transfer $transfer, array $data, User $actor): Transfer
    {
        $values = Validator::make($data, [
            'mileage' => ['required', 'integer', 'min:0', 'max:'.RecordMileage::MAX_MILEAGE],
            'fuel_eighths' => ['required', 'integer', 'between:0,8'],
            'photos' => ['nullable', 'array'],
        ], [], ['mileage' => 'kilométrage', 'fuel_eighths' => 'carburant'])->validate();

        return DB::transaction(function () use ($transfer, $values, $actor): Transfer {
            $locked = Transfer::query()->lockForUpdate()->findOrFail($transfer->id);

            if (! $actor->can('receive', $locked)) {
                throw $locked->status === TransferStatus::InTransit
                    ? TransferException::notAllowed('réception du transfert')
                    : TransferException::invalidStatus($locked->status->label(), 'reçu');
            }

            // C5c, TODO(Q152) : les cases de signature demandées sont signées ou motivées.
            $missing = (bool) config('aviator.transfers.signatures.required') ? TransferSignatures::missing($locked) : [];

            if ($missing !== []) {
                throw TransferException::signaturesMissing(implode(', ', $missing));
            }

            $mileage = (int) $values['mileage'];
            if ($mileage < (int) $locked->departure_mileage) {
                throw TransferException::mileageBelowDeparture((int) $locked->departure_mileage);
            }

            $now = CarbonImmutable::now();
            $vehicle = Vehicle::query()->withoutGlobalScopes()->lockForUpdate()->findOrFail($locked->vehicle_id);

            $this->mileage->handle($vehicle, $mileage, $actor, $locked, $now, "Arrivée du transfert {$locked->number}");
            $vehicle->forceFill(['current_agency_id' => $locked->to_agency_id])->save();
            $this->blocks->release($locked);

            $locked->forceFill([
                'status' => TransferStatus::Received,
                'arrived_at' => $now,
                'arrival_mileage' => $mileage,
                'arrival_fuel_eighths' => (int) $values['fuel_eighths'],
                'received_by' => $actor->id,
                'mileage_gap_km' => $mileage - (int) $locked->departure_mileage - $locked->distance_km,
            ])->save();

            $this->photos->attach($locked, TransferPhoto::ARRIVAL, array_values((array) ($values['photos'] ?? [])), $actor);

            // C5d, TODO(Q154) : nouveaux dommages à l'arrivée signalés au siège (après validation).
            $damages = TransferDamages::newOnArrival($locked);

            if ($damages > 0 && (bool) config('aviator.transfers.damages.notify_head_office')) {
                $recipients = User::query()->permission(Permission::FleetManage->value)->where('is_active', true)->get();
                Notification::send($recipients, TransferDamageNotification::for($locked, $damages));
            }

            return $locked;
        });
    }
}
