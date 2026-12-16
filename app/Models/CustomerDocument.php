<?php

namespace App\Models;

use App\Enums\CustomerDocumentStatus;
use App\Enums\CustomerDocumentType;
use App\Support\Audit\AuditsChanges;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Pièce envoyée par le client depuis l'espace en ligne (L-04, D118) : photo recompressée ou
 * PDF, sur le disque privé. Écrite par App\Domain\CustomerPortal\Profile\MyDocuments,
 * vérifiée ou refusée par App\Domain\Crm\Actions\ReviewCustomerDocument. Document du client,
 * sans agence : l'accès du back-office suit celui de la fiche (CustomerRecordAccess).
 *
 * @property int $id
 * @property string $ulid
 * @property int $customer_id
 * @property int|null $customer_account_id
 * @property CustomerDocumentType $type
 * @property string $file_path
 * @property CustomerDocumentStatus $status
 * @property CarbonImmutable|null $valid_until
 * @property int|null $verified_by
 * @property CarbonImmutable|null $verified_at
 * @property string|null $rejection_reason
 * @property CarbonImmutable|null $created_at
 * @property-read Customer $customer
 * @property-read CustomerAccount|null $account
 */
class CustomerDocument extends Model
{
    use AuditsChanges;
    use HasUlids;

    protected $attributes = [
        'status' => 'sent',
    ];

    protected $fillable = [
        'customer_id', 'customer_account_id', 'type', 'file_path', 'status', 'valid_until', 'verified_by', 'verified_at', 'rejection_reason',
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
            'type' => CustomerDocumentType::class,
            'status' => CustomerDocumentStatus::class,
            'valid_until' => 'immutable_date',
            'verified_at' => 'immutable_datetime',
            'created_at' => 'immutable_datetime',
        ];
    }

    /**
     * Fiche du document, sans portée : l'accès est contrôlé par l'appelant.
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
