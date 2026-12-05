<?php

declare(strict_types=1);

namespace App\Domain\Maintenance\Actions;

use App\Domain\Maintenance\Exceptions\MaintenanceException;
use App\Domain\Maintenance\MaintenanceFiles;
use App\Models\Incident;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * Complète un sinistre encore ouvert (G-06) : date, lieu, circonstances, tiers, assureur,
 * n° de déclaration, constat. Le véhicule et le contrat ne changent pas ; les montants
 * relèvent de SettleIncident.
 */
final class UpdateIncident
{
    /**
     * @param  array<string, mixed>  $data  occurred_at, location, description, third_party, insurer_supplier_id,
     *                                      report_reference, report_file
     */
    public function handle(Incident $incident, array $data, User $actor): Incident
    {
        $values = DeclareIncident::validate($data + ['estimated_amount' => null], withVehicle: false);

        return DB::transaction(function () use ($incident, $values, $actor): Incident {
            $locked = Incident::query()->withoutGlobalScopes()->lockForUpdate()->findOrFail($incident->id);

            if (! $actor->can('update', $locked)) {
                throw MaintenanceException::notAllowed('modification du sinistre');
            }

            $file = MaintenanceFiles::attachReport($locked, $values['report_file']);

            $locked->fill([
                'occurred_at' => $values['occurred_at'],
                'location' => $values['location'],
                'description' => $values['description'],
                'third_party' => $values['third_party'],
                'insurer_supplier_id' => $values['insurer_supplier_id'],
                'report_reference' => $values['report_reference'],
                'report_file_path' => $file ?? $locked->report_file_path,
            ])->save();

            $incident->setRawAttributes($locked->getAttributes(), true);

            return $locked;
        });
    }
}
