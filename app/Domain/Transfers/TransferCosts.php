<?php

declare(strict_types=1);

namespace App\Domain\Transfers;

use App\Enums\ExpenseNature;
use App\Enums\ExpenseStatus;
use App\Enums\TransferStatus;
use App\Models\Expense;
use App\Models\Transfer;
use App\Support\Money\Money;

/**
 * Frais du trajet d'un transfert (complément « Évolutions du parc », C5e, Q146) : dépenses
 * rattachées au transfert, saisies par le siège (expenses.manage, D70) une fois le véhicule
 * parti. Toute nature du trajet : carburant, péage, convoyage (prestataire), autre.
 *
 * - Natures « Péage » et « Convoyage » : paramètre isolé (TODO(Q155)).
 * - Agence de la dépense : l'agence demandeuse, même si l'agence de départ ou le convoyeur a
 *   payé (TODO(Q156)) ; paramètre isolé aviator.transfers.costs.charged_to.
 */
final class TransferCosts
{
    /**
     * @return list<ExpenseNature>
     */
    public static function natures(): array
    {
        $natures = [ExpenseNature::Fuel, ExpenseNature::Toll, ExpenseNature::Conveyance, ExpenseNature::Other];

        return array_values(array_filter($natures, fn (ExpenseNature $nature): bool => in_array($nature, ExpenseNature::offered(), true)));
    }

    public static function natureList(): string
    {
        return implode(', ', array_map(fn (ExpenseNature $nature): string => mb_strtolower($nature->label()), self::natures()));
    }

    public static function acceptsCosts(Transfer $transfer): bool
    {
        return in_array($transfer->status, [TransferStatus::InTransit, TransferStatus::Received], true);
    }

    /**
     * Agence au nom de laquelle la dépense est enregistrée (Q146, TODO(Q156)).
     */
    public static function chargedAgencyId(Transfer $transfer): int
    {
        return config('aviator.transfers.costs.charged_to') === 'departure' ? $transfer->from_agency_id : $transfer->to_agency_id;
    }

    /**
     * Frais enregistrés et annulés du transfert, avec le total des frais enregistrés.
     *
     * @return array{expenses: list<Expense>, total_excl_tax: Money, total_incl_tax: Money}
     */
    public function for(Transfer $transfer): array
    {
        $expenses = $transfer->expenses()->with('supplier')->get()->all();
        $recorded = array_filter($expenses, fn (Expense $expense): bool => $expense->status === ExpenseStatus::Recorded);

        return [
            'expenses' => array_values($expenses),
            'total_excl_tax' => array_reduce($recorded, fn (Money $sum, Expense $expense): Money => $sum->plus($expense->amount_excl_tax), Money::zero()),
            'total_incl_tax' => array_reduce($recorded, fn (Money $sum, Expense $expense): Money => $sum->plus($expense->amount_incl_tax), Money::zero()),
        ];
    }
}
