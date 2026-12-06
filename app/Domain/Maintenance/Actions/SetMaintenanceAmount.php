<?php

declare(strict_types=1);

namespace App\Domain\Maintenance\Actions;

use App\Domain\Maintenance\Exceptions\MaintenanceException;
use App\Domain\Maintenance\MaintenanceFiles;
use App\Enums\MaintenanceAmountKind;
use App\Models\MaintenanceOrder;
use App\Models\User;
use App\Support\Money\Money;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;

/**
 * Montant d'une intervention (BO-Intervention, D70) : devis ou facture, montant HT, mois
 * d'imputation prévu (RG-17), justificatif privé. Admin et super admin seulement. Le
 * montant n'est qu'une indication : la dépense est créée à la fin de l'intervention.
 */
final class SetMaintenanceAmount
{
    /**
     * @param  array<string, mixed>  $data  amount_kind, amount, charge_month, file (dépôt Filament)
     */
    public function handle(MaintenanceOrder $order, array $data, User $actor): MaintenanceOrder
    {
        if (! $actor->can('setAmount', $order)) {
            throw MaintenanceException::notAllowed('montant de l\'intervention');
        }

        $validated = Validator::make($data, [
            'amount_kind' => ['required', Rule::enum(MaintenanceAmountKind::class)],
            'amount' => ['required', 'decimal:0,3', 'min:0', 'max:999999999.999'],
            'charge_month' => ['required', 'date'],
        ], [], [
            'amount_kind' => 'devis ou facture', 'amount' => 'montant HT', 'charge_month' => 'mois d\'imputation',
        ])->validate();

        $order->fill([
            'amount_kind' => MaintenanceAmountKind::from((string) $validated['amount_kind']),
            'amount' => Money::of((string) $validated['amount']),
            'charge_month' => CarbonImmutable::parse((string) $validated['charge_month'])->startOfMonth()->toDateString(),
            'file_path' => MaintenanceFiles::attach($order, $data['file'] ?? null) ?? $order->file_path,
        ])->save();

        return $order->refresh();
    }
}
