<?php

declare(strict_types=1);

namespace App\Domain\Transfers\Actions;

use App\Domain\Availability\BlockRegistry;
use App\Domain\Availability\Period;
use App\Domain\Fleet\Actions\RecordMileage;
use App\Domain\Fleet\DepartureGuard;
use App\Domain\Fleet\DocumentStatusSync;
use App\Domain\Transfers\Exceptions\TransferException;
use App\Domain\Transfers\TransferDamages;
use App\Domain\Transfers\TransferPhotos;
use App\Enums\TransferDriverKind;
use App\Enums\TransferStatus;
use App\Enums\VehicleDocumentType;
use App\Enums\VehicleStatus;
use App\Models\Transfer;
use App\Models\TransferPhoto;
use App\Models\User;
use App\Models\Vehicle;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;

/**
 * Départ d'un transfert accordé (lot E7) par l'agence de départ : kilométrage (relevé du
 * véhicule) et carburant, photos, convoyeur (salarié ou prestataire, Q138), arrivée prévue.
 * Le véhicule est retiré du planning jusqu'à l'arrivée prévue (bloc « Transfert ») ; une
 * réservation déjà posée sur cette période refuse le départ (VehicleUnavailable) : elle se
 * réaffecte d'abord. Le véhicule doit être disponible, réservé plus tard, ou indisponible
 * pour ses seuls documents (Q143 : il peut aller passer sa visite technique ailleurs).
 * Documents (Q143) : sans assurance valide, le départ est refusé ; une visite technique
 * échue est acceptée et notée sur le transfert. Dommages (C5d, TODO(Q153)) : ceux du dernier
 * état des lieux de retour du véhicule sont repris comme état de départ.
 */
final class DepartTransfer
{
    public function __construct(
        private readonly BlockRegistry $blocks,
        private readonly RecordMileage $mileage,
        private readonly TransferPhotos $photos,
        private readonly DepartureGuard $documents,
        private readonly DocumentStatusSync $documentStatus,
    ) {}

    /**
     * @param  array<string, mixed>  $data  mileage, fuel_eighths, driver_kind, driver_name, planned_arrival_at, photos
     */
    public function handle(Transfer $transfer, array $data, User $actor): Transfer
    {
        $values = Validator::make($data, [
            'mileage' => ['required', 'integer', 'min:0', 'max:'.RecordMileage::MAX_MILEAGE],
            'fuel_eighths' => ['required', 'integer', 'between:0,8'],
            'driver_kind' => ['required', Rule::enum(TransferDriverKind::class)],
            'driver_name' => ['required', 'string', 'max:120'],
            'planned_arrival_at' => ['required', 'date'],
            'photos' => ['nullable', 'array'],
        ], [], [
            'mileage' => 'kilométrage', 'fuel_eighths' => 'carburant', 'driver_kind' => 'convoyeur',
            'driver_name' => 'nom du convoyeur', 'planned_arrival_at' => 'arrivée prévue',
        ])->validate();

        $now = CarbonImmutable::now();
        $arrival = CarbonImmutable::parse((string) $values['planned_arrival_at']);

        if (! $arrival->greaterThan($now)) {
            throw TransferException::invalidArrival();
        }

        return DB::transaction(function () use ($transfer, $values, $now, $arrival, $actor): Transfer {
            $locked = Transfer::query()->lockForUpdate()->findOrFail($transfer->id);

            if (! $actor->can('depart', $locked)) {
                throw $locked->status === TransferStatus::Approved
                    ? TransferException::notAllowed('départ du transfert')
                    : TransferException::invalidStatus($locked->status->label(), 'remis au convoyeur');
            }

            $vehicle = Vehicle::query()->withoutGlobalScopes()->findOrFail($locked->vehicle_id);

            if ($vehicle->current_agency_id !== $locked->from_agency_id) {
                throw TransferException::vehicleMoved();
            }

            $ready = in_array($vehicle->status, [VehicleStatus::Available, VehicleStatus::Reserved], true)
                || ($vehicle->status === VehicleStatus::Unavailable && $this->documentStatus->unavailableForDocuments($vehicle));

            if (! $ready) {
                throw TransferException::vehicleNotReady($vehicle->label(), $vehicle->status->label());
            }

            $missing = $this->documents->missingOn($vehicle, $now);

            if (in_array(VehicleDocumentType::Insurance, $missing, true)) {
                throw TransferException::insuranceInvalid($vehicle->label());
            }

            $warning = $missing === [] ? null
                : 'Parti sans '.implode(', ', array_map(fn (VehicleDocumentType $type): string => mb_strtolower($type->label()).' valide', $missing));

            $this->blocks->occupy($vehicle->id, new Period($now, $arrival), $locked, $locked->from_agency_id, 0);
            $this->mileage->handle($vehicle, (int) $values['mileage'], $actor, $locked, $now, "Départ du transfert {$locked->number}");

            $locked->forceFill([
                'status' => TransferStatus::InTransit,
                'driver_kind' => TransferDriverKind::from((string) $values['driver_kind']),
                'driver_name' => trim((string) $values['driver_name']),
                'planned_arrival_at' => $arrival,
                'departed_at' => $now,
                'departure_mileage' => (int) $values['mileage'],
                'departure_fuel_eighths' => (int) $values['fuel_eighths'],
                'departure_document_warning' => $warning,
                'departed_by' => $actor->id,
            ])->save();

            $this->photos->attach($locked, TransferPhoto::DEPARTURE, array_values((array) ($values['photos'] ?? [])), $actor);

            // C5d, TODO(Q153) : état de départ repris du dernier état des lieux de retour.
            TransferDamages::carry($locked, $actor);

            return $locked;
        });
    }
}
