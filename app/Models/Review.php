<?php

declare(strict_types=1);

namespace App\Models;

use App\Support\Agency\BelongsToAgency;
use App\Support\Audit\AuditsChanges;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Avis après location (L-19, D117) : un par contrat clôturé, note de 1 à 5, commentaire
 * facultatif. Écrit par App\Domain\CustomerPortal\Reviews\MyReviews, lu par
 * App\Domain\Crm\ReviewBoard (super admin et admin). Jamais publié, jamais mêlé aux
 * recommandations internes (K-08). Commentaire jamais recopié dans le journal (RG-20).
 *
 * @property int $id
 * @property string $ulid
 * @property int $contract_id
 * @property int $customer_id
 * @property int|null $customer_account_id
 * @property int $agency_id
 * @property int $rating
 * @property string|null $comment
 * @property CarbonImmutable $created_at
 * @property-read Contract $contract
 * @property-read Customer $customer
 */
#[Fillable(['contract_id', 'customer_id', 'customer_account_id', 'agency_id', 'rating', 'comment'])]
class Review extends Model
{
    use AuditsChanges;
    use BelongsToAgency;
    use HasUlids;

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
            'rating' => 'integer',
            'created_at' => 'immutable_datetime',
            'updated_at' => 'immutable_datetime',
        ];
    }

    /**
     * Commentaire jamais recopié dans le journal d'audit (RG-20).
     *
     * @return list<string>
     */
    public function sensitiveAuditAttributes(): array
    {
        return ['comment'];
    }

    /**
     * @return BelongsTo<Contract, $this>
     */
    public function contract(): BelongsTo
    {
        return $this->belongsTo(Contract::class)->withoutGlobalScopes();
    }

    /**
     * @return BelongsTo<Customer, $this>
     */
    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class)->withoutGlobalScopes();
    }
}
