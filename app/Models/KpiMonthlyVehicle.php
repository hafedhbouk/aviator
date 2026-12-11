<?php

declare(strict_types=1);

namespace App\Models;

use App\Support\Agency\BelongsToAgency;
use App\Support\Money\Money;
use App\Support\Money\MoneyCast;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Agrégat mensuel des statistiques d'un véhicule (D79 à D82) : reconstruit à partir des
 * factures, avoirs, dépenses, échéances, contrats et statuts par App\Domain\Statistics ;
 * jamais une source. Agence = agence du véhicule au moment du calcul (portée RG-13).
 *
 * @property int $id
 * @property int $vehicle_id
 * @property int $agency_id
 * @property int|null $vehicle_category_id
 * @property CarbonImmutable $month
 * @property Money $revenue_excl_tax
 * @property Money $charge_leasing
 * @property Money $charge_credit_interest
 * @property Money $charge_maintenance
 * @property Money $charge_repair
 * @property Money $charge_insurance
 * @property Money $charge_road_tax
 * @property Money $charge_inspection
 * @property Money $charge_fuel
 * @property Money $charge_uninsured_claim
 * @property Money $charge_other
 * @property Money $charge_initial_payment
 * @property Money $charge_purchase
 * @property int $rented_days
 * @property int $available_days
 * @property int $immobilised_days
 * @property int $km_driven
 * @property int $contracts_count
 * @property bool $is_dirty
 * @property CarbonImmutable|null $computed_at
 */
class KpiMonthlyVehicle extends Model
{
    use BelongsToAgency;

    /** Charges réelles (dépenses et financements), dans l'ordre des natures de I-01. */
    public const OPERATING_CHARGES = [
        'charge_leasing', 'charge_credit_interest', 'charge_maintenance', 'charge_repair', 'charge_insurance',
        'charge_road_tax', 'charge_inspection', 'charge_fuel', 'charge_uninsured_claim', 'charge_other',
    ];

    /** Charges estimées : apport et prix d'achat répartis (Q19, D81). */
    public const ESTIMATED_CHARGES = ['charge_initial_payment', 'charge_purchase'];

    protected $table = 'kpi_monthly_vehicle';

    protected $guarded = ['id'];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        $money = array_fill_keys(['revenue_excl_tax', ...self::OPERATING_CHARGES, ...self::ESTIMATED_CHARGES], MoneyCast::class);

        return [
            ...$money,
            'month' => 'immutable_date',
            'rented_days' => 'integer',
            'available_days' => 'integer',
            'immobilised_days' => 'integer',
            'km_driven' => 'integer',
            'contracts_count' => 'integer',
            'is_dirty' => 'boolean',
            'computed_at' => 'immutable_datetime',
        ];
    }

    /**
     * Charges du mois : réelles, plus les charges estimées (D81).
     */
    public function totalCharges(): Money
    {
        $total = Money::zero();

        foreach ([...self::OPERATING_CHARGES, ...self::ESTIMATED_CHARGES] as $column) {
            $total = $total->plus($this->{$column});
        }

        return $total;
    }

    /**
     * @return BelongsTo<Vehicle, $this>
     */
    public function vehicle(): BelongsTo
    {
        return $this->belongsTo(Vehicle::class);
    }
}
