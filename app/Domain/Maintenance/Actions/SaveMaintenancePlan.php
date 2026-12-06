<?php

declare(strict_types=1);

namespace App\Domain\Maintenance\Actions;

use App\Domain\Maintenance\Exceptions\MaintenanceException;
use App\Models\MaintenancePlan;
use App\Models\User;
use App\Models\Vehicle;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Validator;

/**
 * Crée ou modifie le plan d'entretien préventif d'un véhicule (G-01, D77) : libellé,
 * intervalle en kilomètres et/ou en mois (au moins un), dernier entretien servant de base
 * à chaque intervalle saisi. Réservé à maintenance.manage (policy) ; un plan ne se
 * supprime pas, il se désactive.
 */
final class SaveMaintenancePlan
{
    public const MAX_INTERVAL_KM = 1_000_000;

    public const MAX_INTERVAL_MONTHS = 120;

    /**
     * @param  array<string, mixed>  $data  label, interval_km, interval_months, last_done_on, last_done_mileage, active
     */
    public function handle(Vehicle $vehicle, ?MaintenancePlan $plan, array $data, User $actor): MaintenancePlan
    {
        $allowed = $plan === null ? $actor->can('create', MaintenancePlan::class) : $actor->can('update', $plan);

        if (! $allowed || ! $actor->can('view', $vehicle) || ($plan !== null && $plan->vehicle_id !== $vehicle->id)) {
            throw MaintenanceException::notAllowed('plan d\'entretien');
        }

        $today = CarbonImmutable::today((string) config('app.timezone'))->toDateString();

        $validated = Validator::make($data, [
            'label' => ['required', 'string', 'min:3', 'max:120'],
            'interval_km' => ['nullable', 'integer', 'min:1', 'max:'.self::MAX_INTERVAL_KM, 'required_without:interval_months'],
            'interval_months' => ['nullable', 'integer', 'min:1', 'max:'.self::MAX_INTERVAL_MONTHS, 'required_without:interval_km'],
            'last_done_on' => ['nullable', 'date', 'before_or_equal:'.$today, 'required_with:interval_months'],
            'last_done_mileage' => ['nullable', 'integer', 'min:0', 'max:'.$vehicle->mileage, 'required_with:interval_km'],
            'active' => ['sometimes', 'boolean'],
        ], [
            'interval_km.required_without' => 'Saisissez un intervalle en kilomètres ou en mois.',
            'interval_months.required_without' => 'Saisissez un intervalle en kilomètres ou en mois.',
            'last_done_mileage.max' => 'Le kilométrage du dernier entretien ne peut dépasser le kilométrage du véhicule.',
        ], [
            'label' => 'libellé', 'interval_km' => 'intervalle (km)', 'interval_months' => 'intervalle (mois)',
            'last_done_on' => 'date du dernier entretien', 'last_done_mileage' => 'kilométrage du dernier entretien',
        ])->validate();

        $int = fn (mixed $value): ?int => $value === null || $value === '' ? null : (int) $value;

        $values = [
            'label' => trim((string) $validated['label']),
            'interval_km' => $int($validated['interval_km'] ?? null),
            'interval_months' => $int($validated['interval_months'] ?? null),
            'last_done_on' => isset($validated['last_done_on']) && $validated['last_done_on'] !== '' ? CarbonImmutable::parse((string) $validated['last_done_on'])->toDateString() : null,
            'last_done_mileage' => $int($validated['last_done_mileage'] ?? null),
            'active' => (bool) ($validated['active'] ?? ($plan === null ? true : $plan->active)),
        ];

        if ($plan === null) {
            return MaintenancePlan::query()->create($values + ['vehicle_id' => $vehicle->id, 'created_by' => $actor->id]);
        }

        $plan->fill($values)->save();

        return $plan;
    }
}
