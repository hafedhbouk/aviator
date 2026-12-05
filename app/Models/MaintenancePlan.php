<?php

declare(strict_types=1);

namespace App\Models;

use App\Support\Audit\AuditsChanges;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Plan d'entretien préventif d'un véhicule (G-01, D77) : intervalle en kilomètres et/ou
 * en mois depuis le dernier entretien. Lu comme le véhicule ; écrit uniquement par
 * App\Domain\Maintenance. Mis à jour à la fin de l'intervention préventive liée.
 *
 * @property int $id
 * @property int $vehicle_id
 * @property string $label
 * @property int|null $interval_km
 * @property int|null $interval_months
 * @property CarbonImmutable|null $last_done_on
 * @property int|null $last_done_mileage
 * @property bool $active
 * @property int|null $created_by
 */
#[Fillable(['vehicle_id', 'label', 'interval_km', 'interval_months', 'last_done_on', 'last_done_mileage', 'active', 'created_by'])]
class MaintenancePlan extends Model
{
    use AuditsChanges;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'interval_km' => 'integer',
            'interval_months' => 'integer',
            'last_done_on' => 'immutable_date',
            'last_done_mileage' => 'integer',
            'active' => 'boolean',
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
     * @return HasMany<MaintenanceOrder, $this>
     */
    public function orders(): HasMany
    {
        return $this->hasMany(MaintenanceOrder::class);
    }
}
