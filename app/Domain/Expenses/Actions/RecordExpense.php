<?php

declare(strict_types=1);

namespace App\Domain\Expenses\Actions;

use App\Domain\Billing\ClosedPeriodGuard;
use App\Domain\Expenses\Exceptions\ExpenseException;
use App\Domain\Expenses\ExpenseAmounts;
use App\Domain\Expenses\ExpenseFiles;
use App\Domain\Transfers\TransferCosts;
use App\Enums\ExpenseNature;
use App\Enums\ExpenseStatus;
use App\Models\Expense;
use App\Models\MaintenanceOrder;
use App\Models\Supplier;
use App\Models\Transfer;
use App\Models\User;
use App\Models\Vehicle;
use App\Models\VehicleDocument;
use App\Support\Authorization\Permission;
use App\Support\Money\Money;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;

/**
 * Enregistre une dépense (G-04, RG-17, E18, D67, D68) : un seul mois d'imputation (premier
 * jour du mois), TVA recopiée de la pièce, contrôle des doublons (fournisseur, n° de pièce,
 * taux, montant HT) sous verrou du fournisseur ; TTC de la pièce contrôlé s'il est saisi.
 * Saisie par expenses.manage, ou par la fin d'une intervention (source), qui crée au plus
 * une dépense (clé unique). Depuis un document du véhicule (assurance, vignette, visite) :
 * une seule dépense par document, liée à lui (D67) ; le montant du document reste informatif.
 * Frais du trajet d'un transfert (C5e, TransferCosts) : saisis par expenses.manage, une fois le
 * véhicule parti ; véhicule du transfert, agence demandeuse (TODO(Q156)), nature du trajet.
 */
final class RecordExpense
{
    /**
     * @param  array<string, mixed>  $data  vehicle_id, agency_id, supplier_id, nature, document_number, spent_on,
     *                                      amount_excl_tax, tax_rate, tax_amount, amount_incl_tax, payment_method_id,
     *                                      charge_month, file_path (pièce déjà rangée) ou file (dépôt), description
     */
    public function handle(array $data, User $actor, ?MaintenanceOrder $source = null, ?VehicleDocument $document = null, ?Transfer $transfer = null): Expense
    {
        if ($source === null && ! $actor->can(Permission::ExpensesManage->value)) {
            throw ExpenseException::notAllowed();
        }

        if ($transfer !== null) {
            $data = ['vehicle_id' => $transfer->vehicle_id, 'agency_id' => TransferCosts::chargedAgencyId($transfer)] + $data;
        }

        $values = $this->validate($data);

        if ($transfer !== null) {
            $this->assertTransferCost($transfer, $values);
        }

        if ($document !== null && $values['vehicle_id'] !== $document->vehicle_id) {
            throw ExpenseException::documentWithoutVehicle();
        }

        $amounts = $this->amounts($values);
        $chargeMonth = CarbonImmutable::parse($values['charge_month'])->startOfMonth();

        if (app(ClosedPeriodGuard::class)->isClosed($chargeMonth)) {
            throw ExpenseException::closedPeriod($chargeMonth->format('m/Y'));
        }

        $agencyId = $values['agency_id']
            ?? ($values['vehicle_id'] !== null ? Vehicle::query()->withoutGlobalScopes()->findOrFail($values['vehicle_id'])->current_agency_id : null);

        return DB::transaction(function () use ($values, $amounts, $agencyId, $actor, $source, $document, $transfer): Expense {
            if ($transfer !== null && ! TransferCosts::acceptsCosts(Transfer::query()->lockForUpdate()->findOrFail($transfer->id))) {
                throw ExpenseException::transferNotDeparted($transfer->number);
            }

            $this->assertNotRecorded($values, $amounts, $document);

            $expense = Expense::query()->create([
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
                'transfer_id' => $transfer?->id,
                'vehicle_document_id' => $document?->id,
                'status' => ExpenseStatus::Recorded,
                'created_by' => $actor->id,
            ]);

            // Justificatif déposé avec la saisie : rangé sous le dossier de la dépense (D21).
            $path = $values['file_path'] === null ? ExpenseFiles::attach($expense, $values['file']) : null;

            if ($path !== null) {
                $expense->forceFill(['file_path' => $path])->save();
            }

            return $expense;
        });
    }

    /**
     * Frais du trajet (le véhicule et l'agence sont imposés par le transfert, plus haut) : nature
     * du trajet, véhicule parti (contrôlé de nouveau sous verrou à l'enregistrement).
     *
     * @param  array{nature: ExpenseNature}  $values
     */
    private function assertTransferCost(Transfer $transfer, array $values): void
    {
        if (! TransferCosts::acceptsCosts($transfer)) {
            throw ExpenseException::transferNotDeparted($transfer->number);
        }

        if (! in_array($values['nature'], TransferCosts::natures(), true)) {
            throw ExpenseException::transferNature(TransferCosts::natureList());
        }
    }

    /**
     * Montants de la pièce ; le TTC, s'il est saisi, est contrôlé contre HT + TVA (D68).
     *
     * @param  array{amount_excl_tax: string, tax_rate: string, tax_amount: string|null, amount_incl_tax: string|null}  $values
     */
    private function amounts(array $values): ExpenseAmounts
    {
        $amounts = ExpenseAmounts::of(
            Money::of($values['amount_excl_tax']),
            $values['tax_rate'],
            $values['tax_amount'] !== null ? Money::of($values['tax_amount']) : null,
        );

        if ($values['amount_incl_tax'] !== null && ! Money::of($values['amount_incl_tax'])->equals($amounts->includingTax)) {
            throw ExpenseException::includingTaxMismatch($amounts->includingTax->format());
        }

        return $amounts;
    }

    /**
     * Sous verrous (fournisseur, document) : une seule dépense par document du véhicule
     * (D67, clé unique), aucun doublon de pièce (RG-17).
     *
     * @param  array{supplier_id: int|null, document_number: string|null}  $values
     */
    private function assertNotRecorded(array $values, ExpenseAmounts $amounts, ?VehicleDocument $document): void
    {
        if ($values['supplier_id'] !== null) {
            Supplier::query()->lockForUpdate()->findOrFail($values['supplier_id']);
        }

        if ($document !== null) {
            VehicleDocument::query()->lockForUpdate()->findOrFail($document->id);

            if (Expense::query()->withoutGlobalScopes()->where('vehicle_document_id', $document->id)->exists()) {
                throw ExpenseException::documentAlreadyRecorded();
            }
        }

        if ($values['supplier_id'] === null || $values['document_number'] === null) {
            return;
        }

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

    /**
     * @param  array<string, mixed>  $data
     * @return array{vehicle_id: int|null, agency_id: int|null, supplier_id: int|null, nature: ExpenseNature, document_number: string|null, spent_on: string, amount_excl_tax: string, tax_rate: string, tax_amount: string|null, amount_incl_tax: string|null, file: mixed, payment_method_id: int|null, charge_month: string, file_path: string|null, description: string|null}
     */
    private function validate(array $data): array
    {
        $validated = Validator::make($data, [
            'vehicle_id' => ['nullable', 'integer', 'exists:vehicles,id', 'required_without:agency_id'],
            'agency_id' => ['nullable', 'integer', 'exists:agencies,id'],
            'supplier_id' => ['nullable', 'integer', Rule::exists('suppliers', 'id')->where('is_active', true)],
            'nature' => ['required', Rule::in(array_map(fn (ExpenseNature $nature): string => $nature->value, ExpenseNature::offered()))],
            'document_number' => ['nullable', 'string', 'max:64'],
            'spent_on' => ['required', 'date'],
            'amount_excl_tax' => ['required', 'decimal:0,3', 'min:0', 'max:999999999.999'],
            'tax_rate' => ['required', 'decimal:0,4', 'min:0', 'max:100'],
            'tax_amount' => ['nullable', 'decimal:0,3', 'min:0', 'max:999999999.999'],
            'amount_incl_tax' => ['nullable', 'decimal:0,3', 'min:0', 'max:999999999.999'],
            'file' => ['nullable'],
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
            'amount_incl_tax' => $str($validated['amount_incl_tax'] ?? null),
            'file' => $validated['file'] ?? null,
            'payment_method_id' => $int($validated['payment_method_id'] ?? null),
            'charge_month' => (string) $validated['charge_month'],
            'file_path' => $str($validated['file_path'] ?? null),
            'description' => $str($validated['description'] ?? null),
        ];
    }
}
