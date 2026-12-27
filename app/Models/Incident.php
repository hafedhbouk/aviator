<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\IncidentStatus;
use App\Support\Agency\BelongsToAgency;
use App\Support\Audit\AuditsChanges;
use App\Support\Documents\HasSequenceNumber;
use App\Support\Money\Money;
use App\Support\Money\MoneyCast;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Sinistre (G-06, numéro SN-) : déclaration à l'assureur, montants estimé et indemnisé.
 * Aucune facturation au client ici : elle passe par la facturation de la phase 6 (D76).
 * Document de l'agence (RG-13), jamais supprimé ; écrit uniquement par
 * App\Domain\Maintenance.
 *
 * @property int $id
 * @property string $number
 * @property int $vehicle_id
 * @property int $agency_id
 * @property int|null $contract_id
 * @property int|null $damage_file_id
 * @property int|null $transfer_id
 * @property CarbonImmutable $occurred_at
 * @property string|null $location
 * @property string $description
 * @property string|null $third_party
 * @property int|null $insurer_supplier_id
 * @property string|null $report_reference
 * @property string|null $report_file_path
 * @property Money|null $estimated_amount
 * @property Money|null $indemnified_amount
 * @property IncidentStatus $status
 * @property CarbonImmutable|null $closed_at
 * @property int|null $created_by
 * @property CarbonImmutable $created_at
 */
#[Fillable([
    'number', 'vehicle_id', 'agency_id', 'contract_id', 'damage_file_id', 'transfer_id', 'occurred_at', 'location', 'description',
    'third_party', 'insurer_supplier_id', 'report_reference', 'report_file_path', 'estimated_amount',
    'indemnified_amount', 'status', 'closed_at', 'created_by',
])]
class Incident extends Model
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
            'status' => IncidentStatus::class,
            'occurred_at' => 'immutable_datetime',
            'estimated_amount' => MoneyCast::class,
            'indemnified_amount' => MoneyCast::class,
            'closed_at' => 'immutable_datetime',
            'created_at' => 'immutable_datetime',
        ];
    }

    /**
     * Circonstances et tiers : jamais recopiés dans le journal d'audit (RG-20).
     *
     * @return list<string>
     */
    public function sensitiveAuditAttributes(): array
    {
        return ['description', 'third_party'];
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
     * @return BelongsTo<DamageFile, $this>
     */
    public function damageFile(): BelongsTo
    {
        return $this->belongsTo(DamageFile::class);
    }

    /**
     * Transfert d'où le sinistre a été déclaré (C5d, Q154).
     *
     * @return BelongsTo<Transfer, $this>
     */
    public function transfer(): BelongsTo
    {
        return $this->belongsTo(Transfer::class);
    }

    /**
     * @return BelongsTo<Supplier, $this>
     */
    public function insurer(): BelongsTo
    {
        return $this->belongsTo(Supplier::class, 'insurer_supplier_id');
    }

    /**
     * Journal daté des étapes (lot E5, D142), du plus ancien au plus récent.
     *
     * @return HasMany<IncidentStep, $this>
     */
    public function steps(): HasMany
    {
        return $this->hasMany(IncidentStep::class)->orderBy('occurred_on')->orderBy('id');
    }

    /**
     * Ordres de réparation rattachés au sinistre (lot E5).
     *
     * @return HasMany<MaintenanceOrder, $this>
     */
    public function repairOrders(): HasMany
    {
        return $this->hasMany(MaintenanceOrder::class)->withoutGlobalScopes()->orderBy('planned_start_at');
    }
}
