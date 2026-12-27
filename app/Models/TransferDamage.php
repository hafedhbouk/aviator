<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\DamageSeverity;
use App\Enums\VehicleZone;
use App\Support\Audit\AuditsChanges;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Dommage d'un transfert (complément « Évolutions du parc », C5d) : au départ, repris du dernier
 * état des lieux de retour (`is_new` faux, `carried_from_id`) ou ajouté par l'agent de départ ;
 * à l'arrivée, nouveau dommage constaté par l'agence d'arrivée. Zone, description, gravité, sans
 * position sur le schéma. Écrit uniquement par RecordTransferDamage et DepartTransfer.
 *
 * @property int $id
 * @property int $transfer_id
 * @property string $stage « departure » ou « arrival »
 * @property VehicleZone $zone
 * @property string $description
 * @property DamageSeverity $severity
 * @property bool $is_new
 * @property int|null $carried_from_id
 * @property int|null $recorded_by
 * @property CarbonImmutable $created_at
 */
#[Fillable(['transfer_id', 'stage', 'zone', 'description', 'severity', 'is_new', 'carried_from_id', 'recorded_by'])]
class TransferDamage extends Model
{
    use AuditsChanges;

    public const DEPARTURE = TransferPhoto::DEPARTURE;

    public const ARRIVAL = TransferPhoto::ARRIVAL;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'zone' => VehicleZone::class,
            'severity' => DamageSeverity::class,
            'is_new' => 'boolean',
            'created_at' => 'immutable_datetime',
            'updated_at' => 'immutable_datetime',
        ];
    }

    /**
     * @return BelongsTo<Transfer, $this>
     */
    public function transfer(): BelongsTo
    {
        return $this->belongsTo(Transfer::class);
    }
}
