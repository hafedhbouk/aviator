<?php

declare(strict_types=1);

namespace App\Domain\Maintenance\Actions;

use App\Domain\Maintenance\Exceptions\MaintenanceException;
use App\Domain\Maintenance\ImmobilisationState;
use App\Enums\IncidentStatus;
use App\Models\Incident;
use App\Models\User;
use App\Models\Vehicle;
use App\Support\Money\Money;
use Carbon\CarbonImmutable;
use Closure;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;

/**
 * Suite d'un sinistre (G-06, D76), par maintenance.manage :
 *
 * - **assess** (expertise) : montant estimé, n° de déclaration ; le véhicule sort de
 *   l'indisponibilité due au sinistre (une réparation passe par une intervention) ;
 * - **indemnify** : montant indemnisé par l'assureur ;
 * - **close** : clôture ; libère aussi le véhicule si l'expertise n'a pas eu lieu.
 *
 * Aucune facturation au client ni aucune dépense ici : la franchise passe par la
 * facturation, le coût non couvert par une dépense « Sinistre non couvert » (D76).
 */
final class SettleIncident
{
    public function __construct(private readonly ImmobilisationState $state) {}

    /**
     * @param  array<string, mixed>  $data  estimated_amount, report_reference
     */
    public function assess(Incident $incident, array $data, User $actor): Incident
    {
        $values = Validator::make($data, [
            'estimated_amount' => ['required', 'decimal:0,3', 'min:0', 'max:999999999.999'],
            'report_reference' => ['nullable', 'string', 'max:64'],
        ], [], ['estimated_amount' => 'montant estimé', 'report_reference' => 'n° de déclaration'])->validate();

        return $this->apply($incident, $actor, [IncidentStatus::Open], 'expertise', function (Incident $locked) use ($values, $actor): void {
            $locked->fill([
                'estimated_amount' => Money::of((string) $values['estimated_amount']),
                'report_reference' => ($values['report_reference'] ?? null) ?: $locked->report_reference,
                'status' => IncidentStatus::Assessed,
            ])->save();

            $this->state->release($this->vehicleOf($locked), $actor, "Expertise du sinistre {$locked->number}");
        });
    }

    /**
     * @param  array<string, mixed>  $data  indemnified_amount
     */
    public function indemnify(Incident $incident, array $data, User $actor): Incident
    {
        $values = Validator::make($data, [
            'indemnified_amount' => ['required', 'decimal:0,3', 'min:0', 'max:999999999.999'],
        ], [], ['indemnified_amount' => 'montant indemnisé'])->validate();

        return $this->apply($incident, $actor, [IncidentStatus::Assessed], 'indemnisation', function (Incident $locked) use ($values): void {
            $locked->fill([
                'indemnified_amount' => Money::of((string) $values['indemnified_amount']),
                'status' => IncidentStatus::Indemnified,
            ])->save();
        });
    }

    public function close(Incident $incident, User $actor): Incident
    {
        $allowed = [IncidentStatus::Open, IncidentStatus::Assessed, IncidentStatus::Indemnified];

        return $this->apply($incident, $actor, $allowed, 'clôture', function (Incident $locked) use ($actor): void {
            $locked->fill(['status' => IncidentStatus::Closed, 'closed_at' => CarbonImmutable::now()])->save();

            $this->state->release($this->vehicleOf($locked), $actor, "Clôture du sinistre {$locked->number}");
        });
    }

    /**
     * @param  list<IncidentStatus>  $from
     * @param  Closure(Incident): void  $change
     */
    private function apply(Incident $incident, User $actor, array $from, string $operation, Closure $change): Incident
    {
        return DB::transaction(function () use ($incident, $actor, $from, $operation, $change): Incident {
            $locked = Incident::query()->withoutGlobalScopes()->lockForUpdate()->findOrFail($incident->id);

            if (! $actor->can('settle', $locked)) {
                throw MaintenanceException::notAllowed("{$operation} du sinistre");
            }

            if (! in_array($locked->status, $from, true)) {
                throw MaintenanceException::invalidIncidentStatus($locked->status->label(), $operation);
            }

            $change($locked);
            $incident->setRawAttributes($locked->getAttributes(), true);

            return $locked;
        });
    }

    private function vehicleOf(Incident $incident): Vehicle
    {
        return Vehicle::query()->withoutGlobalScopes()->lockForUpdate()->findOrFail($incident->vehicle_id);
    }
}
