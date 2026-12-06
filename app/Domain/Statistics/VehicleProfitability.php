<?php

declare(strict_types=1);

namespace App\Domain\Statistics;

use App\Models\Vehicle;
use App\Support\Money\Money;

/**
 * Rentabilité d'un véhicule sur une période (I-06 à I-10), lue dans l'agrégat.
 * Estimation de gestion, pas un résultat comptable.
 */
final readonly class VehicleProfitability
{
    /**
     * @param  Money  $operatingCharges  charges réelles (dépenses, loyers, intérêts)
     * @param  Money  $estimatedCharges  apport et prix d'achat répartis (Q19)
     * @param  string|null  $profitability  marge ÷ coût total engagé, en % à une décimale ; null sans charge
     * @param  int|null  $breakEvenDays  jours de location par mois pour couvrir les charges ; null sans location sur 12 mois
     */
    public function __construct(
        public Vehicle $vehicle,
        public Money $revenue,
        public Money $operatingCharges,
        public Money $estimatedCharges,
        public Money $charges,
        public Money $margin,
        public ?string $profitability,
        public ?int $breakEvenDays,
        public Money $margin12Months,
        public Money $repairs12Months,
        public bool $negativeMargin,
        public bool $repairsAboveThreshold,
    ) {}

    /** Alerte « véhicule à revoir » (I-10). */
    public function needsReview(): bool
    {
        return $this->negativeMargin || $this->repairsAboveThreshold;
    }
}
