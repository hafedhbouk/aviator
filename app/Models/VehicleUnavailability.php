<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\UnavailabilityReason;
use App\Support\Agency\BelongsToAgency;
use App\Support\Audit\AuditsChanges;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Mise à l'écart manuelle d'un véhicule (G-07) : motif, début, fin éventuelle. Les
 * interventions et les sinistres portent leur propre période d'immobilisation. Document
 * de l'agence (RG-13) ; écrit uniquement par App\Domain\Maintenance.
 *
 * @property int $id
 * @property int $vehicle_id
 * @property int $agency_id
 * @property UnavailabilityReason $reason
 * @property CarbonImmutable $starts_at
 * @property CarbonImmutable|null $ends_at
 * @property string|null $notes
 * @property int|null $created_by
 */
#[Fillable(['vehicle_id', 'agency_id', 'reason', 'starts_at', 'ends_at', 'notes', 'created_by'])]
class VehicleUnavailability extends Model
{
    use AuditsChanges;
    use BelongsToAgency;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'reason' => UnavailabilityReason::class,
            'starts_at' => 'immutable_datetime',
            'ends_at' => 'immutable_datetime',
        ];
    }

    /**
     * @return BelongsTo<Vehicle, $this>
     */
    public function vehicle(): BelongsTo
    {
        return $this->belongsTo(Vehicle::class)->withoutGlobalScopes();
    }
}
