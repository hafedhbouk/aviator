<?php

namespace App\Models;

use App\Enums\CustomerRequestStatus;
use App\Enums\CustomerRequestType;
use App\Support\Agency\BelongsToAgency;
use App\Support\Audit\AuditsChanges;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Demande de l'espace client à l'agence (D116) : prolongation d'un contrat en cours (L-15),
 * modification ou annulation hors délai (L-11). Document de l'agence du contrat ou de la
 * réservation (RG-13). Rattachement d'un compte (L-02, D112) : fiche retrouvée (`customer_id`),
 * agence de la fiche. Écrite par App\Domain\CustomerPortal\Rentals et traitée par
 * App\Domain\Rental\Actions\ReviewCustomerRequest ; le motif d'un refus reste au back-office.
 *
 * @property int $id
 * @property string $ulid
 * @property int $customer_account_id
 * @property int $agency_id
 * @property int|null $reservation_id
 * @property int|null $contract_id
 * @property int|null $customer_id
 * @property CustomerRequestType $type
 * @property array<string, mixed> $payload
 * @property CustomerRequestStatus $status
 * @property int|null $handled_by
 * @property CarbonImmutable|null $handled_at
 * @property string|null $refusal_reason
 * @property CarbonImmutable|null $created_at
 * @property-read Contract|null $contract
 * @property-read Reservation|null $reservation
 * @property-read CustomerAccount $account
 * @property-read Customer|null $customer
 */
class CustomerRequest extends Model
{
    use AuditsChanges;
    use BelongsToAgency;
    use HasUlids;

    protected $attributes = [
        'status' => 'open',
    ];

    protected $fillable = [
        'customer_account_id', 'agency_id', 'reservation_id', 'contract_id', 'customer_id', 'type', 'payload', 'status',
        'handled_by', 'handled_at', 'refusal_reason',
    ];

    /**
     * La clé primaire reste numérique : seule la colonne « ulid » reçoit un ULID (D110).
     *
     * @return list<string>
     */
    public function uniqueIds(): array
    {
        return ['ulid'];
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'type' => CustomerRequestType::class,
            'status' => CustomerRequestStatus::class,
            'payload' => 'array',
            'handled_at' => 'immutable_datetime',
            'created_at' => 'immutable_datetime',
        ];
    }

    /** Nouvelle date de retour demandée (prolongation). */
    public function requestedEndsAt(): ?CarbonImmutable
    {
        $value = $this->payload['new_ends_at'] ?? null;

        return is_string($value) ? CarbonImmutable::parse($value) : null;
    }

    /**
     * Réservation visée (modification, annulation : L-11), sans portée : l'agence est celle de la demande.
     *
     * @return BelongsTo<Reservation, $this>
     */
    public function reservation(): BelongsTo
    {
        return $this->belongsTo(Reservation::class)->withoutGlobalScopes();
    }

    /**
     * @return BelongsTo<Contract, $this>
     */
    public function contract(): BelongsTo
    {
        return $this->belongsTo(Contract::class)->withoutGlobalScopes();
    }

    /**
     * Fiche retrouvée par un rattachement (L-02).
     *
     * @return BelongsTo<Customer, $this>
     */
    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class)->withoutGlobalScopes();
    }

    /**
     * @return BelongsTo<CustomerAccount, $this>
     */
    public function account(): BelongsTo
    {
        return $this->belongsTo(CustomerAccount::class, 'customer_account_id');
    }
}
