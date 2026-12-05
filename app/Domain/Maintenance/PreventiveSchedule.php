<?php

declare(strict_types=1);

namespace App\Domain\Maintenance;

use App\Models\MaintenancePlan;
use App\Models\Vehicle;
use Carbon\CarbonImmutable;

/**
 * Calcule l'échéance d'un plan d'entretien préventif (G-01, D77) : dernier entretien
 * + intervalle, en kilomètres (kilométrage courant du véhicule) et/ou en mois (date du
 * jour). Une échéance dont la base manque (dernier entretien inconnu) reste inconnue.
 */
final class PreventiveSchedule
{
    public function for(MaintenancePlan $plan, ?Vehicle $vehicle = null, ?CarbonImmutable $today = null): PreventiveDue
    {
        $today = ($today ?? CarbonImmutable::today((string) config('app.timezone')))->startOfDay();
        $vehicle ??= $plan->vehicle;

        $dueOn = $plan->interval_months !== null && $plan->last_done_on !== null
            ? $plan->last_done_on->startOfDay()->addMonthsNoOverflow($plan->interval_months)
            : null;

        $dueMileage = $plan->interval_km !== null && $plan->last_done_mileage !== null
            ? $plan->last_done_mileage + $plan->interval_km
            : null;

        return new PreventiveDue(
            plan: $plan,
            dueOn: $dueOn,
            dueMileage: $dueMileage,
            daysLeft: $dueOn !== null ? (int) $today->diffInDays($dueOn, false) : null,
            kmLeft: $dueMileage !== null && $vehicle !== null ? $dueMileage - (int) $vehicle->mileage : null,
        );
    }
}
