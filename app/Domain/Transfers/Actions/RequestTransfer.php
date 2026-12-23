<?php

declare(strict_types=1);

namespace App\Domain\Transfers\Actions;

use App\Domain\Approvals\Actions\RequestApproval;
use App\Domain\Transfers\Exceptions\TransferException;
use App\Enums\ApprovalType;
use App\Enums\TransferStatus;
use App\Enums\VehicleStatus;
use App\Models\Agency;
use App\Models\Transfer;
use App\Models\User;
use App\Models\Vehicle;
use App\Support\Sequences\SequenceAllocator;
use App\Support\Sequences\SequenceDefinition;
use App\Support\Sequences\SequencePeriod;
use App\Support\Ui\Format;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;

/**
 * Demande de transfert (avenant « Évolutions du parc », lot E7, Q138) par l'agence qui a
 * besoin du véhicule (ou le siège pour elle) : véhicule d'une autre agence, motif, date
 * souhaitée, distance prévue du trajet. Une demande d'approbation part au super admin
 * (approbations existantes, D46) ; le transfert attend son accord. Un seul transfert ouvert
 * par véhicule.
 */
final class RequestTransfer
{
    public const SEQUENCE_PREFIX = 'TR';

    public function __construct(
        private readonly SequenceAllocator $sequences,
        private readonly RequestApproval $approvals,
    ) {}

    public static function sequence(): SequenceDefinition
    {
        return new SequenceDefinition(self::SEQUENCE_PREFIX, SequencePeriod::Year, 5);
    }

    /**
     * @param  array<string, mixed>  $data  vehicle_id, to_agency_id, needed_on, distance_km, reason
     */
    public function handle(array $data, User $actor): Transfer
    {
        $values = Validator::make($data, [
            'vehicle_id' => ['required', 'integer', 'exists:vehicles,id'],
            'to_agency_id' => ['required', 'integer', 'exists:agencies,id'],
            'needed_on' => ['required', 'date', 'after_or_equal:today'],
            'distance_km' => ['required', 'integer', 'between:1,2000'],
            'reason' => ['required', 'string', 'min:'.RequestApproval::MIN_REASON_LENGTH, 'max:500'],
        ], [], [
            'vehicle_id' => 'véhicule', 'to_agency_id' => 'agence demandeuse', 'needed_on' => 'date souhaitée',
            'distance_km' => 'distance prévue', 'reason' => 'motif',
        ])->validate();

        $toAgencyId = (int) $values['to_agency_id'];

        if (! $actor->can('create', Transfer::class) || ! $actor->canActOnAgency($toAgencyId)) {
            throw TransferException::notAllowed('demande de transfert pour cette agence');
        }

        $this->sequences->prepare(self::sequence());

        return DB::transaction(function () use ($values, $toAgencyId, $actor): Transfer {
            $vehicle = Vehicle::query()->withoutGlobalScopes()->lockForUpdate()->findOrFail((int) $values['vehicle_id']);

            if ($vehicle->status === VehicleStatus::Retired) {
                throw TransferException::vehicleRetired($vehicle->label());
            }

            if ($vehicle->current_agency_id === $toAgencyId) {
                throw TransferException::sameAgency();
            }

            $open = Transfer::query()->where('vehicle_id', $vehicle->id)
                ->whereIn('status', [TransferStatus::Requested->value, TransferStatus::Approved->value, TransferStatus::InTransit->value])
                ->value('number');

            if ($open !== null) {
                throw TransferException::alreadyOpen((string) $open);
            }

            $neededOn = CarbonImmutable::parse((string) $values['needed_on'])->toDateString();
            $transfer = Transfer::query()->create([
                'number' => $this->sequences->next(self::sequence()),
                'vehicle_id' => $vehicle->id,
                'from_agency_id' => $vehicle->current_agency_id,
                'to_agency_id' => $toAgencyId,
                'status' => TransferStatus::Requested,
                'reason' => trim((string) $values['reason']),
                'needed_on' => $neededOn,
                'distance_km' => (int) $values['distance_km'],
                'requested_by' => $actor->id,
            ]);

            $agencies = Agency::query()->whereIn('id', [$vehicle->current_agency_id, $toAgencyId])->pluck('name', 'id');
            $approval = $this->approvals->handle(ApprovalType::Transfer, $transfer, $toAgencyId, [
                'document_number' => $transfer->number,
                'vehicle' => $vehicle->label(),
                'from_agency' => (string) ($agencies[$vehicle->current_agency_id] ?? ''),
                'to_agency' => (string) ($agencies[$toAgencyId] ?? ''),
                'needed_on' => Format::date(CarbonImmutable::parse($neededOn)),
                'distance_km' => $transfer->distance_km,
            ], $transfer->reason, $actor);

            $transfer->forceFill(['approval_request_id' => $approval->id])->save();

            return $transfer;
        });
    }
}
