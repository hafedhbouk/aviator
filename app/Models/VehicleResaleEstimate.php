<?php

namespace App\Models;

use App\Support\Money\Money;
use App\Support\Money\MoneyCast;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Prix de revente estimés d'un véhicule, aujourd'hui et dans 12 mois (lot E8, D145, Q137),
 * saisis par le super admin ; chaque saisie est gardée, la plus récente fait foi.
 *
 * @property int $id
 * @property int $vehicle_id
 * @property Money $now_amount
 * @property Money $in_twelve_months_amount
 * @property string|null $note
 * @property int|null $created_by
 * @property CarbonImmutable $created_at
 */
#[Fillable(['vehicle_id', 'now_amount', 'in_twelve_months_amount', 'note', 'created_by'])]
class VehicleResaleEstimate extends Model
{
    protected function casts(): array
    {
        return [
            'now_amount' => MoneyCast::class,
            'in_twelve_months_amount' => MoneyCast::class,
            'created_at' => 'immutable_datetime',
            'updated_at' => 'immutable_datetime',
        ];
    }

    /**
     * @return BelongsTo<Vehicle, $this>
     */
    public function vehicle(): BelongsTo
    {
        return $this->belongsTo(Vehicle::class);
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function author(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }
}
