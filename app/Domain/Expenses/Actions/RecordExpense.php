<?php

declare(strict_types=1);

namespace App\Domain\Expenses\Actions;

use App\Domain\Expenses\Exceptions\ExpenseException;
use App\Domain\Expenses\ExpenseAmounts;
use App\Enums\ExpenseNature;
use App\Enums\ExpenseStatus;
use App\Models\Expense;
use App\Models\MaintenanceOrder;
use App\Models\Supplier;
use App\Models\User;
use App\Models\Vehicle;
use App\Support\Authorization\Permission;
use App\Support\Money\Money;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;

/**
 * Enregistre une dépense (G-04, RG-17, E18, D67, D68) : un seul mois d'imputation (premier
 * jour du mois), TVA recopiée de la pièce, contrôle des doublons (fournisseur, n° de pièce,
 * taux, montant HT) sous verrou du fournisseur. Saisie par expenses.manage, ou par la fin
 * d'une intervention (source), qui crée au plus une dépense (clé unique).
 */
final class RecordExpense
{
    /**
     * @param  array<string, mixed>  $data  vehicle_id, agency_id, supplier_id, nature, document_number, spent_on,
     *                                      amount_excl_tax, tax_rate, tax_amount, payment_method_id, charge_month,
     *                                      file_path, description
     */
    public function handle(array $data, User $actor, ?MaintenanceOrder $source = null): Expense
    {
        if ($source === null && ! $actor->can(Permission::ExpensesManage->value)) {
            throw ExpenseException::notAllowed();
        }

        $values = $this->validate($data);
        $amounts = ExpenseAmounts::of(
            Money::of((string) $values['amount_excl_tax']),
            (string) $values['tax_rate'],
            isset($values['tax_amount']) && $values['tax_amount'] !== '' ? Money::of((string) $values['tax_amount']) : null,
        );

        $agencyId = $values['agency_id'] ?? null;

        if ($agencyId === null && $values['vehicle_id'] !== null) {
            $agencyId = Vehicle::query()->withoutGlobalScopes()->findOrFail($values['vehicle_id'])->current_agency_id;
        }

        return DB::transaction(function () use ($values, $amounts, $agencyId, $actor, $source): Expense {
            if ($values['supplier_id'] !== null) {
                Supplier::query()->lockForUpdate()->findOrFail($values['supplier_id']);
            }

            if ($values['supplier_id'] !== null && $values['document_number'] !== null) {
                $duplicate = Expense::query()->withoutGlobalScopes()
                    ->where('supplier_id', $values['supplier_id'])
                    ->where('document_number', $values['document_number'])
                    ->where('tax_rate', $amounts->taxRate)
                    ->where('amount_excl_tax', $amounts->excludingTax->toDecimalString())
                    ->where('status', ExpenseStatus::Recorded->value)
                    ->exists();

                if ($duplicate) {
                    throw ExpenseException::duplicate($values['document_number']);
                }
            }

            return Expense::query()->create([
                'vehicle_id' => $values['vehicle_id'],
                'agency_id' => $agencyId,
                'supplier_id' => $values['supplier_id'],
                'nature' => $values['nature'],
                'document_number' => $values['document_number'],
                'spent_on' => $values['spent_on'],
                'amount_excl_tax' => $amounts->excludingTax,
                'tax_rate' => $amounts->taxRate,
                'tax_amount' => $amounts->tax,
                'amount_incl_tax' => $amounts->includingTax,
                'payment_method_id' => $values['payment_method_id'],
                'charge_month' => CarbonImmutable::parse((string) $values['charge_month'])->startOfMonth()->toDateString(),
                'file_path' => $values['file_path'],
                'description' => $values['description'],
                'maintenance_order_id' => $source?->id,
                'status' => ExpenseStatus::Recorded,
                'created_by' => $actor->id,
            ]);
        });
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array{vehicle_id: int|null, agency_id: int|null, supplier_id: int|null, nature: ExpenseNature, document_number: string|null, spent_on: string, amount_excl_tax: string, tax_rate: string, tax_amount: string|null, payment_method_id: int|null, charge_month: string, file_path: string|null, description: string|null}
     */
    private function validate(array $data): array
    {
        $validated = Validator::make($data, [
            'vehicle_id' => ['nullable', 'integer', 'exists:vehicles,id', 'required_without:agency_id'],
            'agency_id' => ['nullable', 'integer', 'exists:agencies,id'],
            'supplier_id' => ['nullable', 'integer', Rule::exists('suppliers', 'id')->where('is_active', true)],
            'nature' => ['required', Rule::enum(ExpenseNature::class)],
            'document_number' => ['nullable', 'string', 'max:64'],
            'spent_on' => ['required', 'date'],
            'amount_excl_tax' => ['required', 'decimal:0,3', 'min:0', 'max:999999999.999'],
            'tax_rate' => ['required', 'decimal:0,4', 'min:0', 'max:100'],
            'tax_amount' => ['nullable', 'decimal:0,3', 'min:0', 'max:999999999.999'],
            'payment_method_id' => ['nullable', 'integer', 'exists:payment_methods,id'],
            'charge_month' => ['required', 'date'],
            'file_path' => ['nullable', 'string', 'max:255'],
            'description' => ['nullable', 'string', 'max:255'],
        ], [], [
            'vehicle_id' => 'véhicule', 'agency_id' => 'agence', 'supplier_id' => 'fournisseur', 'nature' => 'nature',
            'document_number' => 'n° de pièce', 'spent_on' => 'date de la dépense', 'amount_excl_tax' => 'montant HT',
            'tax_rate' => 'taux de TVA', 'tax_amount' => 'TVA', 'payment_method_id' => 'mode de paiement',
            'charge_month' => 'mois d\'imputation',
        ])->validate();

        $int = fn (mixed $value): ?int => $value === null || $value === '' ? null : (int) $value;
        $str = fn (mixed $value): ?string => $value === null || trim((string) $value) === '' ? null : trim((string) $value);

        return [
            'vehicle_id' => $int($validated['vehicle_id'] ?? null),
            'agency_id' => $int($validated['agency_id'] ?? null),
            'supplier_id' => $int($validated['supplier_id'] ?? null),
            'nature' => ExpenseNature::from((string) $validated['nature']),
            'document_number' => $str($validated['document_number'] ?? null),
            'spent_on' => (string) $validated['spent_on'],
            'amount_excl_tax' => (string) $validated['amount_excl_tax'],
            'tax_rate' => (string) $validated['tax_rate'],
            'tax_amount' => $str($validated['tax_amount'] ?? null),
            'payment_method_id' => $int($validated['payment_method_id'] ?? null),
            'charge_month' => (string) $validated['charge_month'],
            'file_path' => $str($validated['file_path'] ?? null),
            'description' => $str($validated['description'] ?? null),
        ];
    }
}
