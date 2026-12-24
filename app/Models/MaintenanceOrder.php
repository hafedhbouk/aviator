<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\MaintenanceAmountKind;
use App\Enums\MaintenanceOrderStatus;
use App\Enums\MaintenanceType;
use App\Support\Agency\BelongsToAgency;
use App\Support\Audit\AuditsChanges;
use App\Support\Documents\HasSequenceNumber;
use App\Support\Money\Money;
use App\Support\Money\MoneyCast;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasOne;

/**
 * Ordre de maintenance (G-02, G-03, numéro OR-) : entretien, réparation ou contrôle
 * technique. Démarré, il met le véhicule « En maintenance » et l'occupe dans le planning ;
 * terminé, il crée une seule dépense (D67, D69). Document de l'agence (RG-13), jamais
 * supprimé ; écrit uniquement par App\Domain\Maintenance.
 *
 * @property int $id
 * @property string $number
 * @property int $vehicle_id
 * @property int $agency_id
 * @property MaintenanceType $type
 * @property int|null $supplier_id
 * @property int|null $maintenance_plan_id
 * @property int|null $contract_id
 * @property int|null $incident_id
 * @property CarbonImmutable $planned_start_at
 * @property CarbonImmutable $planned_end_at
 * @property CarbonImmutable|null $started_at
 * @property CarbonImmutable|null $ended_at
 * @property int|null $ended_mileage
 * @property MaintenanceAmountKind|null $amount_kind
 * @property Money|null $amount
 * @property CarbonImmutable|null $charge_month
 * @property string|null $file_path
 * @property MaintenanceOrderStatus $status
 * @property string $description
 * @property string|null $cancellation_reason
 * @property CarbonImmutable|null $cancelled_at
 * @property int|null $cancelled_by
 * @property int|null $created_by
 * @property CarbonImmutable $created_at
 */
#[Fillable([
    'number', 'vehicle_id', 'agency_id', 'type', 'supplier_id', 'maintenance_plan_id', 'contract_id', 'incident_id',
    'planned_start_at', 'planned_end_at', 'started_at', 'ended_at', 'ended_mileage', 'amount_kind', 'amount',
    'charge_month', 'file_path', 'status', 'description', 'cancellation_reason', 'cancelled_at', 'cancelled_by', 'created_by',
])]
class MaintenanceOrder extends Model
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
            'type' => MaintenanceType::class,
            'status' => MaintenanceOrderStatus::class,
            'amount_kind' => MaintenanceAmountKind::class,
            'amount' => MoneyCast::class,
            'planned_start_at' => 'immutable_datetime',
            'planned_end_at' => 'immutable_datetime',
            'started_at' => 'immutable_datetime',
            'ended_at' => 'immutable_datetime',
            'ended_mileage' => 'integer',
            'charge_month' => 'immutable_date',
            'cancelled_at' => 'immutable_datetime',
            'created_at' => 'immutable_datetime',
        ];
    }

    /**
     * @return BelongsTo<Vehicle, $this>
     */
    public function vehicle(): BelongsTo
    {
        return $this->belongsTo(Vehicle::class)->withoutGlobalScopes();
    }

    /**
     * @return BelongsTo<Supplier, $this>
     */
    public function supplier(): BelongsTo
    {
        return $this->belongsTo(Supplier::class);
    }

    /**
     * @return BelongsTo<MaintenancePlan, $this>
     */
    public function plan(): BelongsTo
    {
        return $this->belongsTo(MaintenancePlan::class, 'maintenance_plan_id');
    }

    /**
     * Sinistre à l'origine de la réparation (lot E5).
     *
     * @return BelongsTo<Incident, $this>
     */
    public function incident(): BelongsTo
    {
        return $this->belongsTo(Incident::class)->withoutGlobalScopes();
    }

    /**
     * @return BelongsTo<Contract, $this>
     */
    public function contract(): BelongsTo
    {
        return $this->belongsTo(Contract::class)->withoutGlobalScopes();
    }

    /**
     * Dépense créée à la fin de l'intervention (une seule, D67).
     *
     * @return HasOne<Expense, $this>
     */
    public function expense(): HasOne
    {
        return $this->hasOne(Expense::class)->withoutGlobalScopes();
    }
}
