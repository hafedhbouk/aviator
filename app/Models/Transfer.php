<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\TransferDriverKind;
use App\Enums\TransferStatus;
use App\Support\Audit\AuditsChanges;
use App\Support\Documents\HasSequenceNumber;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Transfert d'un véhicule entre deux agences (avenant « Évolutions du parc », lot E7, numéro
 * TR-). Concerne deux agences : lisible par l'une et l'autre (TransferPolicy, scope
 * `visibleTo`), sans colonne agency_id unique.
 *
 * @property int $id
 * @property string $number
 * @property int $vehicle_id
 * @property int $from_agency_id
 * @property int $to_agency_id
 * @property TransferStatus $status
 * @property string $reason
 * @property CarbonImmutable $needed_on
 * @property int $distance_km
 * @property int|null $approval_request_id
 * @property int|null $requested_by
 * @property TransferDriverKind|null $driver_kind
 * @property string|null $driver_name
 * @property CarbonImmutable|null $planned_arrival_at
 * @property CarbonImmutable|null $departed_at
 * @property int|null $departure_mileage
 * @property int|null $departure_fuel_eighths
 * @property string|null $departure_document_warning
 * @property int|null $departed_by
 * @property CarbonImmutable|null $arrived_at
 * @property int|null $arrival_mileage
 * @property int|null $arrival_fuel_eighths
 * @property int|null $received_by
 * @property int|null $mileage_gap_km écart entre le trajet relevé et le trajet prévu, en km (signé)
 * @property string|null $cancellation_reason
 * @property CarbonImmutable|null $cancelled_at
 * @property CarbonImmutable $created_at
 */
#[Fillable([
    'number', 'vehicle_id', 'from_agency_id', 'to_agency_id', 'status', 'reason', 'needed_on', 'distance_km',
    'approval_request_id', 'requested_by', 'driver_kind', 'driver_name', 'planned_arrival_at', 'departed_at',
    'departure_mileage', 'departure_fuel_eighths', 'departed_by', 'arrived_at', 'arrival_mileage',
    'arrival_fuel_eighths', 'received_by', 'mileage_gap_km', 'cancellation_reason', 'cancelled_at',
])]
class Transfer extends Model
{
    use AuditsChanges;
    use HasSequenceNumber;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'status' => TransferStatus::class,
            'driver_kind' => TransferDriverKind::class,
            'needed_on' => 'immutable_date',
            'distance_km' => 'integer',
            'planned_arrival_at' => 'immutable_datetime',
            'departed_at' => 'immutable_datetime',
            'departure_mileage' => 'integer',
            'departure_fuel_eighths' => 'integer',
            'arrived_at' => 'immutable_datetime',
            'arrival_mileage' => 'integer',
            'arrival_fuel_eighths' => 'integer',
            'mileage_gap_km' => 'integer',
            'cancelled_at' => 'immutable_datetime',
            'created_at' => 'immutable_datetime',
        ];
    }

    /**
     * Nom du convoyeur : donnée personnelle, jamais recopiée dans le journal d'audit.
     *
     * @return list<string>
     */
    public function sensitiveAuditAttributes(): array
    {
        return ['driver_name'];
    }

    /**
     * Transferts qui concernent une des agences de l'utilisateur (départ ou arrivée) ; tous
     * pour le siège.
     *
     * @param  Builder<Transfer>  $query
     * @return Builder<Transfer>
     */
    public function scopeVisibleTo(Builder $query, User $user): Builder
    {
        if ($user->canActOnAllAgencies()) {
            return $query;
        }

        $ids = $user->authorizedAgencyIds();

        return $query->where(fn (Builder $inner) => $inner->whereIn('from_agency_id', $ids)->orWhereIn('to_agency_id', $ids));
    }

    /**
     * @return BelongsTo<Vehicle, $this>
     */
    public function vehicle(): BelongsTo
    {
        return $this->belongsTo(Vehicle::class)->withoutGlobalScopes();
    }

    /**
     * @return BelongsTo<Agency, $this>
     */
    public function fromAgency(): BelongsTo
    {
        return $this->belongsTo(Agency::class, 'from_agency_id');
    }

    /**
     * @return BelongsTo<Agency, $this>
     */
    public function toAgency(): BelongsTo
    {
        return $this->belongsTo(Agency::class, 'to_agency_id');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function requester(): BelongsTo
    {
        return $this->belongsTo(User::class, 'requested_by');
    }

    /**
     * @return BelongsTo<ApprovalRequest, $this>
     */
    public function approvalRequest(): BelongsTo
    {
        return $this->belongsTo(ApprovalRequest::class);
    }

    /**
     * @return HasMany<TransferPhoto, $this>
     */
    public function photos(): HasMany
    {
        return $this->hasMany(TransferPhoto::class)->orderBy('id');
    }

    /**
     * Frais du trajet (C5e) : dépenses rattachées au transfert.
     *
     * @return HasMany<Expense, $this>
     */
    public function expenses(): HasMany
    {
        return $this->hasMany(Expense::class)->orderBy('spent_on')->orderBy('id');
    }

    /**
     * Signatures du départ et de l'arrivée (C5c).
     *
     * @return HasMany<TransferSignature, $this>
     */
    public function signatures(): HasMany
    {
        return $this->hasMany(TransferSignature::class)->orderBy('id');
    }

    /**
     * Dommages du départ et de l'arrivée (C5d).
     *
     * @return HasMany<TransferDamage, $this>
     */
    public function damages(): HasMany
    {
        return $this->hasMany(TransferDamage::class)->orderBy('id');
    }

    /**
     * Sinistres déclarés depuis le transfert (C5d, Q154).
     *
     * @return HasMany<Incident, $this>
     */
    public function incidents(): HasMany
    {
        return $this->hasMany(Incident::class)->orderBy('id');
    }
}
