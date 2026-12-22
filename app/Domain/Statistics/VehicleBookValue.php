<?php

declare(strict_types=1);

namespace App\Domain\Statistics;

use App\Enums\FinancingType;
use App\Models\Vehicle;
use App\Models\VehicleFinancing;
use App\Support\Money\Money;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;

/**
 * Valeur nette de gestion d'un véhicule (avenant « Évolutions du parc », lot E2, D140) :
 * part du prix d'achat (véhicule acheté) ou de l'apport (leasing) déjà comptée en charge
 * estimée par les statistiques, et reste à répartir. Même méthode que MonthlyVehicleKpis
 * (Q19) : aucune règle nouvelle. Estimation de gestion, pas un amortissement comptable.
 */
final class VehicleBookValue
{
    /**
     * Situation à la fin du mois de `$at` (par défaut le mois en cours) ; null si rien
     * n'est réparti (ni prix d'achat d'un véhicule acheté, ni apport de leasing).
     *
     * @return array{kind: 'purchase'|'initial_payment', amount: Money, start: CarbonImmutable, months: int, default_months: bool, elapsed_months: int, spread: Money, remaining: Money, last_month: CarbonImmutable}|null
     */
    public function for(Vehicle $vehicle, ?CarbonInterface $at = null): ?array
    {
        $month = MonthlyVehicleKpis::monthStart($at ?? CarbonImmutable::now());

        // Durée nulle : rien n'est réparti, comme dans les statistiques (linearShare).
        $purchase = MonthlyVehicleKpis::purchaseBasis($vehicle);
        if ($purchase !== null && $purchase['months'] >= 1) {
            return self::situation('purchase', $purchase['amount'], $purchase['start'], $purchase['months'], $purchase['default_months'], $month);
        }

        $financing = VehicleFinancing::query()
            ->where('vehicle_id', $vehicle->id)
            ->where('type', FinancingType::Leasing->value)
            ->orderByDesc('first_due_on')->first();
        $basis = $financing === null ? null : MonthlyVehicleKpis::initialPaymentBasis($financing, $vehicle);

        return $basis === null || $basis['months'] < 1 ? null : self::situation('initial_payment', $basis['amount'], $basis['start'], $basis['months'], false, $month);
    }

    /**
     * @param  'purchase'|'initial_payment'  $kind
     * @return array{kind: 'purchase'|'initial_payment', amount: Money, start: CarbonImmutable, months: int, default_months: bool, elapsed_months: int, spread: Money, remaining: Money, last_month: CarbonImmutable}
     */
    private static function situation(string $kind, Money $amount, CarbonImmutable $start, int $months, bool $defaultMonths, CarbonImmutable $month): array
    {
        // Mois déjà répartis, mois en cours compris, comme l'agrégat du mois en cours.
        $elapsed = $month->lessThan($start) ? 0 : min($months, (int) $start->diffInMonths($month) + 1);
        $spread = array_reduce(array_slice($amount->allocate($months), 0, $elapsed), fn (Money $sum, Money $share): Money => $sum->plus($share), Money::zero());

        return [
            'kind' => $kind,
            'amount' => $amount,
            'start' => $start,
            'months' => $months,
            'default_months' => $defaultMonths,
            'elapsed_months' => $elapsed,
            'spread' => $spread,
            'remaining' => $amount->minus($spread),
            'last_month' => $start->addMonthsNoOverflow($months - 1),
        ];
    }
}
