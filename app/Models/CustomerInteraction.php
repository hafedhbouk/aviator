<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\InteractionType;
use App\Support\Agency\BelongsToAgency;
use App\Support\Audit\AuditsChanges;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasOne;

/**
 * Interaction avec un client (K-14) : document de l'agence qui l'a saisie (RG-13).
 * Journal : seule la « suite donnée » se complète après coup. Objet, texte et suite ne
 * sont jamais copiés dans le journal d'audit ni dans une notification (RG-20).
 * Écrit uniquement par App\Domain\Crm\Actions\RecordInteraction et RecordFollowUp.
 *
 * @property int $id
 * @property int $customer_id
 * @property int $agency_id
 * @property int|null $user_id
 * @property InteractionType $type
 * @property string $subject
 * @property string $body
 * @property string|null $follow_up
 * @property CarbonImmutable $occurred_at
 * @property CarbonImmutable $created_at
 */
#[Fillable(['customer_id', 'agency_id', 'user_id', 'type', 'subject', 'body', 'follow_up', 'occurred_at'])]
class CustomerInteraction extends Model
{
    use AuditsChanges;
    use BelongsToAgency;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'type' => InteractionType::class,
            'occurred_at' => 'immutable_datetime',
            'created_at' => 'immutable_datetime',
            'updated_at' => 'immutable_datetime',
        ];
    }

    /**
     * Textes libres jamais recopiés dans le journal d'audit (RG-20).
     *
     * @return list<string>
     */
    public function sensitiveAuditAttributes(): array
    {
        return ['subject', 'body', 'follow_up'];
    }

    /**
     * @return BelongsTo<Customer, $this>
     */
    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class);
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function author(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    /**
     * @return HasOne<Complaint, $this>
     */
    public function complaint(): HasOne
    {
        return $this->hasOne(Complaint::class, 'interaction_id');
    }
}
