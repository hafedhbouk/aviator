<?php

declare(strict_types=1);

namespace App\Domain\Maintenance\Actions;

use App\Domain\Expenses\Actions\RecordExpense;
use App\Domain\Fleet\Actions\RecordMileage;
use App\Domain\Maintenance\Exceptions\MaintenanceException;
use App\Domain\Maintenance\MaintenanceFiles;
use App\Domain\Maintenance\MaintenanceVehicleState;
use App\Enums\ExpenseNature;
use App\Enums\MaintenanceAmountKind;
use App\Enums\MaintenanceOrderStatus;
use App\Enums\MaintenanceType;
use App\Models\MaintenanceOrder;
use App\Models\MaintenancePlan;
use App\Models\User;
use App\Models\Vehicle;
use App\Support\Money\Money;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * Termine une intervention (G-03, D67, D69) : le véhicule redevient « Disponible » si plus
 * rien n'est en cours, l'occupation est libérée, et la facture du fournisseur devient
 * **une** dépense du mois d'imputation (clé unique), avec son justificatif, obligatoire
 * (BO-Intervention). Une intervention sans coût (garantie, contrôle gratuit) se déclare
 * explicitement, sans justificatif. Admin et super admin seulement (D70).
 */
final class CompleteMaintenanceOrder
{
    public function __construct(
        private readonly MaintenanceVehicleState $state,
        private readonly RecordExpense $expenses,
        private readonly RecordMileage $mileage,
    ) {}

    /**
     * @param  array<string, mixed>  $data  without_cost (bool), ended_mileage, et pour la dépense : amount_excl_tax,
     *                                      tax_rate, tax_amount, document_number, spent_on, payment_method_id,
     *                                      charge_month, file (dépôt Filament, sinon celui de l'ordre)
     */
    public function handle(MaintenanceOrder $order, array $data, User $actor): MaintenanceOrder
    {
        $withoutCost = (bool) ($data['without_cost'] ?? false);

        if (! $withoutCost && in_array($data['amount_excl_tax'] ?? null, [null, ''], true)) {
            throw MaintenanceException::costRequired();
        }

        return DB::transaction(function () use ($order, $data, $actor, $withoutCost): MaintenanceOrder {
            $locked = MaintenanceOrder::query()->withoutGlobalScopes()->lockForUpdate()->findOrFail($order->id);

            if (! $actor->can('complete', $locked)) {
                throw $locked->status === MaintenanceOrderStatus::InProgress
                    ? MaintenanceException::notAllowed('fin de l\'intervention')
                    : MaintenanceException::invalidStatus($locked->status->label(), 'fin');
            }

            $now = CarbonImmutable::now();
            $endedMileage = isset($data['ended_mileage']) && $data['ended_mileage'] !== '' ? (int) $data['ended_mileage'] : null;

            if ($endedMileage !== null) {
                $vehicle = Vehicle::query()->withoutGlobalScopes()->findOrFail($locked->vehicle_id);

                if ($endedMileage !== $vehicle->mileage) {
                    $this->mileage->handle($vehicle, $endedMileage, $actor, source: $locked, recordedAt: $now);
                }
            }

            if (! $withoutCost) {
                $file = MaintenanceFiles::attach($locked, $data['file'] ?? null) ?? $locked->file_path;

                if ($file === null) {
                    throw MaintenanceException::invoiceFileRequired();
                }

                $chargeMonth = $data['charge_month'] ?? $locked->charge_month?->toDateString() ?? $now->toDateString();
                $expense = $this->expenses->handle([
                    'vehicle_id' => $locked->vehicle_id,
                    'agency_id' => $locked->agency_id,
                    'supplier_id' => $locked->supplier_id,
                    'nature' => self::natureFor($locked->type)->value,
                    'document_number' => $data['document_number'] ?? null,
                    'spent_on' => $data['spent_on'] ?? $now->toDateString(),
                    'amount_excl_tax' => $data['amount_excl_tax'],
                    'tax_rate' => $data['tax_rate'] ?? null,
                    'tax_amount' => $data['tax_amount'] ?? null,
                    'payment_method_id' => $data['payment_method_id'] ?? null,
                    'charge_month' => $chargeMonth,
                    'file_path' => $file,
                    'description' => "Intervention {$locked->number}",
                ], $actor, $locked);

                $locked->fill([
                    'amount_kind' => MaintenanceAmountKind::Invoice,
                    'amount' => Money::of($expense->amount_excl_tax->toDecimalString()),
                    'charge_month' => $expense->charge_month->toDateString(),
                    'file_path' => $expense->file_path,
                ]);
            }

            $locked->fill([
                'status' => MaintenanceOrderStatus::Done,
                'ended_at' => $now,
                'ended_mileage' => $endedMileage,
            ])->save();

            $this->updatePlan($locked, $now);
            $this->state->leave($locked, $actor, "Fin de l'intervention {$locked->number}");
            $order->setRawAttributes($locked->getAttributes(), true);

            return $locked;
        });
    }

    /**
     * Entretien préventif lié à un plan (D77) : le dernier entretien devient celui-ci
     * (date de fin, kilométrage relevé à la fin ou kilométrage courant), ce qui ouvre
     * le cycle suivant.
     */
    private function updatePlan(MaintenanceOrder $order, CarbonImmutable $endedAt): void
    {
        if ($order->maintenance_plan_id === null) {
            return;
        }

        $plan = MaintenancePlan::query()->lockForUpdate()->find($order->maintenance_plan_id);

        if ($plan === null) {
            return;
        }

        $mileage = $order->ended_mileage
            ?? Vehicle::query()->withoutGlobalScopes()->whereKey($order->vehicle_id)->value('mileage');

        $plan->fill([
            'last_done_on' => $endedAt->timezone((string) config('app.timezone'))->toDateString(),
            'last_done_mileage' => $mileage !== null ? (int) $mileage : $plan->last_done_mileage,
        ])->save();
    }

    public static function natureFor(MaintenanceType $type): ExpenseNature
    {
        return match ($type) {
            MaintenanceType::Preventive => ExpenseNature::Maintenance,
            MaintenanceType::Repair => ExpenseNature::Repair,
            MaintenanceType::Inspection => ExpenseNature::TechnicalInspection,
        };
    }
}
