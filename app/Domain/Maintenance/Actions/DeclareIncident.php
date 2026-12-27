<?php

declare(strict_types=1);

namespace App\Domain\Maintenance\Actions;

use App\Domain\Maintenance\Exceptions\MaintenanceException;
use App\Domain\Maintenance\ImmobilisationState;
use App\Domain\Maintenance\MaintenanceFiles;
use App\Enums\ContractStatus;
use App\Enums\IncidentStatus;
use App\Enums\TransferStatus;
use App\Enums\VehicleDocumentType;
use App\Enums\VehicleStatus;
use App\Models\Contract;
use App\Models\DamageFile;
use App\Models\Incident;
use App\Models\Transfer;
use App\Models\User;
use App\Models\Vehicle;
use App\Models\VehicleDocument;
use App\Support\Authorization\Permission;
use App\Support\Money\Money;
use App\Support\Sequences\SequenceAllocator;
use App\Support\Sequences\SequenceDefinition;
use App\Support\Sequences\SequencePeriod;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;

/**
 * Déclare un sinistre (G-06, BO-Sinistre, numéro SN-) : véhicule visible par l'auteur
 * (l'agence déclare pour les véhicules qu'elle détient, D70), date passée, lieu,
 * circonstances, tiers, assureur (repris de l'assurance du véhicule), constat.
 *
 * - Contrat : celui donné (même véhicule), sinon le contrat en cours du véhicule loué ;
 *   dossier de dommage facultatif, du même contrat.
 * - Transfert (C5d, TODO(Q154)) : sinistre déclaré par le siège depuis un transfert reçu du même
 *   véhicule.
 * - Montant estimé : maintenance.manage seulement.
 * - Véhicule non loué → « Indisponible » jusqu'à l'expertise ; loué → statut inchangé
 *   jusqu'au retour du contrat (D69).
 * - Aucune facturation au client : elle reste dans la facturation (D76).
 */
final class DeclareIncident
{
    public const SEQUENCE_PREFIX = 'SN';

    public const MIN_DESCRIPTION_LENGTH = 10;

    public function __construct(
        private readonly SequenceAllocator $sequences,
        private readonly ImmobilisationState $state,
    ) {}

    public static function sequence(): SequenceDefinition
    {
        return new SequenceDefinition(self::SEQUENCE_PREFIX, SequencePeriod::Year, 5);
    }

    /**
     * Assureur proposé : compagnie de la dernière assurance du véhicule.
     */
    public static function insurerOf(Vehicle $vehicle): ?int
    {
        $id = VehicleDocument::query()
            ->where('vehicle_id', $vehicle->id)
            ->where('type', VehicleDocumentType::Insurance->value)
            ->whereNotNull('supplier_id')
            ->orderByDesc('valid_until')
            ->value('supplier_id');

        return $id !== null ? (int) $id : null;
    }

    /**
     * @param  array<string, mixed>  $data  vehicle_id, contract_id, damage_file_id, transfer_id, occurred_at, location, description,
     *                                      third_party, insurer_supplier_id, report_reference, report_file, estimated_amount
     */
    public function handle(array $data, User $actor): Incident
    {
        $values = $this->validate($data);
        $vehicle = Vehicle::query()->withoutGlobalScopes()->findOrFail($values['vehicle_id']);

        if (! $actor->can('create', Incident::class) || ! $actor->can('view', $vehicle)) {
            throw MaintenanceException::notAllowed('déclaration d\'un sinistre sur ce véhicule');
        }

        if ($vehicle->status === VehicleStatus::Retired) {
            throw MaintenanceException::vehicleRetired($vehicle->label());
        }

        if ($values['estimated_amount'] !== null && ! $actor->can(Permission::MaintenanceManage->value)) {
            throw MaintenanceException::notAllowed('montant estimé du sinistre');
        }

        $contractId = $this->contractFor($vehicle, $values['contract_id']);

        $transferId = $this->transferFor($vehicle, $values['transfer_id'], $actor);

        if ($values['damage_file_id'] !== null
            && ($contractId === null || ! DamageFile::query()->whereKey($values['damage_file_id'])->where('contract_id', $contractId)->exists())) {
            throw MaintenanceException::damageFileMismatch();
        }

        return DB::transaction(function () use ($values, $vehicle, $actor, $contractId, $transferId): Incident {
            $incident = Incident::query()->create([
                'number' => $this->sequences->next(self::sequence()),
                'vehicle_id' => $vehicle->id,
                'agency_id' => $vehicle->current_agency_id,
                'contract_id' => $contractId,
                'damage_file_id' => $values['damage_file_id'],
                'transfer_id' => $transferId,
                'occurred_at' => $values['occurred_at'],
                'location' => $values['location'],
                'description' => $values['description'],
                'third_party' => $values['third_party'],
                'insurer_supplier_id' => $values['insurer_supplier_id'] ?? self::insurerOf($vehicle),
                'report_reference' => $values['report_reference'],
                'estimated_amount' => $values['estimated_amount'] !== null ? Money::of($values['estimated_amount']) : null,
                'status' => IncidentStatus::Open,
                'created_by' => $actor->id,
            ]);

            $file = MaintenanceFiles::attachReport($incident, $values['report_file']);

            if ($file !== null) {
                $incident->forceFill(['report_file_path' => $file])->save();
            }

            $locked = Vehicle::query()->withoutGlobalScopes()->lockForUpdate()->findOrFail($vehicle->id);
            $this->state->hold($locked, $incident, $actor, "Sinistre {$incident->number}");

            return $incident;
        });
    }

    /**
     * Transfert d'où le sinistre est déclaré (C5d, TODO(Q154)) : par le siège (fleet.manage), sur un
     * transfert reçu du même véhicule ; refusé si le paramètre isolé incident_from_transfer est faux.
     */
    private function transferFor(Vehicle $vehicle, ?int $transferId, User $actor): ?int
    {
        if ($transferId === null) {
            return null;
        }

        $transfer = Transfer::query()->find($transferId);

        if (! (bool) config('aviator.transfers.damages.incident_from_transfer')
            || $transfer === null
            || $transfer->vehicle_id !== $vehicle->id
            || $transfer->status !== TransferStatus::Received
            || ! $actor->can(Permission::FleetManage->value)) {
            throw MaintenanceException::transferMismatch();
        }

        return $transfer->id;
    }

    private function contractFor(Vehicle $vehicle, ?int $contractId): ?int
    {
        if ($contractId !== null) {
            $matches = Contract::query()->withoutGlobalScopes()->whereKey($contractId)->where('vehicle_id', $vehicle->id)->exists();

            if (! $matches) {
                throw MaintenanceException::contractMismatch();
            }

            return $contractId;
        }

        if ($vehicle->status !== VehicleStatus::Rented) {
            return null;
        }

        $active = Contract::query()->withoutGlobalScopes()
            ->where('vehicle_id', $vehicle->id)
            ->where('status', ContractStatus::Active->value)
            ->value('id');

        return $active !== null ? (int) $active : null;
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array{vehicle_id: int, contract_id: int|null, damage_file_id: int|null, transfer_id: int|null, occurred_at: CarbonImmutable, location: string|null, description: string, third_party: string|null, insurer_supplier_id: int|null, report_reference: string|null, report_file: mixed, estimated_amount: string|null}
     */
    public static function validate(array $data, bool $withVehicle = true): array
    {
        $validated = Validator::make($data, [
            'vehicle_id' => $withVehicle ? ['required', 'integer', 'exists:vehicles,id'] : ['nullable'],
            'contract_id' => ['nullable', 'integer'],
            'damage_file_id' => ['nullable', 'integer'],
            'transfer_id' => ['nullable', 'integer'],
            'occurred_at' => ['required', 'date'],
            'location' => ['nullable', 'string', 'max:255'],
            'description' => ['required', 'string', 'min:'.self::MIN_DESCRIPTION_LENGTH, 'max:5000'],
            'third_party' => ['nullable', 'string', 'max:2000'],
            'insurer_supplier_id' => ['nullable', 'integer', Rule::exists('suppliers', 'id')],
            'report_reference' => ['nullable', 'string', 'max:64'],
            'estimated_amount' => ['nullable', 'decimal:0,3', 'min:0', 'max:999999999.999'],
        ], [], [
            'vehicle_id' => 'véhicule', 'occurred_at' => 'date et heure', 'location' => 'lieu', 'description' => 'circonstances',
            'third_party' => 'tiers', 'insurer_supplier_id' => 'assureur', 'report_reference' => 'n° de déclaration',
            'estimated_amount' => 'montant estimé',
        ])->validate();

        $occurredAt = CarbonImmutable::parse((string) $validated['occurred_at']);

        if ($occurredAt->greaterThan(CarbonImmutable::now())) {
            throw MaintenanceException::occurredInFuture();
        }

        $int = fn (mixed $value): ?int => $value === null || $value === '' ? null : (int) $value;
        $str = fn (mixed $value): ?string => $value === null || trim((string) $value) === '' ? null : trim((string) $value);

        return [
            'vehicle_id' => (int) ($validated['vehicle_id'] ?? 0),
            'contract_id' => $int($validated['contract_id'] ?? null),
            'damage_file_id' => $int($validated['damage_file_id'] ?? null),
            'transfer_id' => $int($validated['transfer_id'] ?? null),
            'occurred_at' => $occurredAt,
            'location' => $str($validated['location'] ?? null),
            'description' => trim((string) $validated['description']),
            'third_party' => $str($validated['third_party'] ?? null),
            'insurer_supplier_id' => $int($validated['insurer_supplier_id'] ?? null),
            'report_reference' => $str($validated['report_reference'] ?? null),
            'report_file' => $data['report_file'] ?? null,
            'estimated_amount' => $str($validated['estimated_amount'] ?? null),
        ];
    }
}
