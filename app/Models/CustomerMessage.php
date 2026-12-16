<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\CustomerMessageStatus;
use App\Enums\CustomerMessageType;
use App\Support\Agency\BelongsToAgency;
use App\Support\Audit\AuditsChanges;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Demande envoyée depuis l'espace client (L-18, lot L13) : question, réclamation ou
 * modification d'une réservation, et son fil de réponses. Document de l'agence de la location
 * concernée, sinon de l'agence d'origine du client (RG-13, AgencyScope). Écrite par
 * App\Domain\CustomerPortal\Messages\MyMessages, répondue par
 * App\Domain\Crm\Actions\ReplyToCustomerMessage. Liée au CRM : interaction (K-14), réclamation
 * (K-15). Objet et textes jamais recopiés dans un journal ni une notification (RG-20).
 *
 * @property int $id
 * @property string $ulid
 * @property int $customer_id
 * @property int|null $customer_account_id
 * @property int $agency_id
 * @property CustomerMessageType $type
 * @property int|null $contract_id
 * @property int|null $reservation_id
 * @property string $subject
 * @property CustomerMessageStatus $status
 * @property int|null $interaction_id
 * @property int|null $complaint_id
 * @property CarbonImmutable|null $last_reply_at
 * @property CarbonImmutable|null $customer_read_at
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 * @property-read Customer $customer
 * @property-read Agency $agency
 * @property-read Contract|null $contract
 * @property-read Reservation|null $reservation
 * @property-read Collection<int, CustomerMessageReply> $replies
 */
#[Fillable([
    'customer_id', 'customer_account_id', 'agency_id', 'type', 'contract_id', 'reservation_id', 'subject', 'status',
    'interaction_id', 'complaint_id', 'last_reply_at', 'customer_read_at',
])]
class CustomerMessage extends Model
{
    use AuditsChanges;
    use BelongsToAgency;
    use HasUlids;

    protected $attributes = [
        'status' => 'sent',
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
            'type' => CustomerMessageType::class,
            'status' => CustomerMessageStatus::class,
            'last_reply_at' => 'immutable_datetime',
            'customer_read_at' => 'immutable_datetime',
            'created_at' => 'immutable_datetime',
            'updated_at' => 'immutable_datetime',
        ];
    }

    /**
     * Objet jamais recopié dans le journal d'audit (RG-20).
     *
     * @return list<string>
     */
    public function sensitiveAuditAttributes(): array
    {
        return ['subject'];
    }

    /**
     * @return BelongsTo<Customer, $this>
     */
    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class)->withoutGlobalScopes();
    }

    /**
     * @return BelongsTo<Contract, $this>
     */
    public function contract(): BelongsTo
    {
        return $this->belongsTo(Contract::class)->withoutGlobalScopes();
    }

    /**
     * @return BelongsTo<Reservation, $this>
     */
    public function reservation(): BelongsTo
    {
        return $this->belongsTo(Reservation::class)->withoutGlobalScopes();
    }

    /**
     * @return HasMany<CustomerMessageReply, $this>
     */
    public function replies(): HasMany
    {
        return $this->hasMany(CustomerMessageReply::class)->orderBy('id');
    }
}
