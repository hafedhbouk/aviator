<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\FineMatchState;
use App\Enums\FineStatus;
use App\Support\Agency\BelongsToAgency;
use App\Support\Audit\AuditsChanges;
use App\Support\Documents\HasSequenceNumber;
use App\Support\Money\Money;
use App\Support\Money\MoneyCast;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Amende (avenant « Évolutions du parc », lot E6, numéro AM-) : avis de contravention, contrat
 * retrouvé d'après la date et l'heure, agence concernée (celle du contrat, sinon celle qui
 * détenait le véhicule), décision et paiement. Aucune refacturation (Q135).
 *
 * @property int $id
 * @property string $number
 * @property string $notice_number
 * @property string $authority
 * @property string $nature
 * @property CarbonImmutable $offence_at
 * @property string|null $location
 * @property int $vehicle_id
 * @property string $plate_number
 * @property Money $amount
 * @property CarbonImmutable $due_on
 * @property string|null $file_path
 * @property int $agency_id
 * @property int|null $contract_id
 * @property FineMatchState $match_state
 * @property FineStatus $status
 * @property string|null $decision_note
 * @property CarbonImmutable|null $decided_at
 * @property int|null $decided_by
 * @property CarbonImmutable|null $paid_on
 * @property int|null $created_by
 * @property CarbonImmutable $created_at
 */
#[Fillable([
    'number', 'notice_number', 'authority', 'nature', 'offence_at', 'location', 'vehicle_id', 'plate_number',
    'amount', 'due_on', 'file_path', 'agency_id', 'contract_id', 'match_state', 'status', 'decision_note',
    'decided_at', 'decided_by', 'paid_on', 'created_by',
])]
class Fine extends Model
{
    use AuditsChanges;
    use BelongsToAgency;
    use HasSequenceNumber;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'offence_at' => 'immutable_datetime',
            'amount' => MoneyCast::class,
            'due_on' => 'immutable_date',
            'match_state' => FineMatchState::class,
            'status' => FineStatus::class,
            'decided_at' => 'immutable_datetime',
            'paid_on' => 'immutable_date',
            'created_at' => 'immutable_datetime',
        ];
    }

    /**
     * Rien de personnel dans l'amende elle-même : le conducteur se lit sur le contrat.
     *
     * @return list<string>
     */
    public function sensitiveAuditAttributes(): array
    {
        return ['decision_note'];
    }

    /**
     * @return BelongsTo<Vehicle, $this>
     */
    public function vehicle(): BelongsTo
    {
        return $this->belongsTo(Vehicle::class)->withoutGlobalScopes();
    }

    /**
     * @return BelongsTo<Contract, $this>
     */
    public function contract(): BelongsTo
    {
        return $this->belongsTo(Contract::class)->withoutGlobalScopes();
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function decider(): BelongsTo
    {
        return $this->belongsTo(User::class, 'decided_by');
    }
}
