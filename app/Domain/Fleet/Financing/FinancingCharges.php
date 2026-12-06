<?php

declare(strict_types=1);

namespace App\Domain\Fleet\Financing;

use App\Enums\FinancingType;
use App\Models\FinancingInstallment;
use App\Support\Money\Money;
use Carbon\CarbonImmutable;

/**
 * Charges de financement d'un mois (scénario 15, RG-17), réutilisées par les
 * statistiques de la phase 9 :
 * - leasing : loyer **HT** de chaque échéance du mois (Q57 : HT, sous réserve) ;
 * - crédit : **intérêts** seulement (Q59 : le capital n'est pas une charge, le prix
 *   d'achat étant réparti à part, Q19).
 * Chaque échéance est comptée une seule fois, au mois de son échéance (`charge_month`,
 * Q58), qu'elle soit pointée ou non. L'apport initial est réparti en phase 9 (Q19).
 */
final class FinancingCharges
{
    public function forVehicleAndMonth(int $vehicleId, CarbonImmutable $month): Money
    {
        return $this->forMonth($month)[$vehicleId] ?? Money::zero();
    }

    /**
     * Charges d'une suite de mois d'échéance (bornes incluses), par véhicule et par type :
     * mêmes règles que forMonth (leasing HT, crédit : intérêts). Rapports de coûts (G-08).
     *
     * @param  int|null  $supplierId  société de leasing ou banque
     * @return array<int, array{leasing: Money, credit: Money}>
     */
    public function forMonths(CarbonImmutable $fromMonth, CarbonImmutable $toMonth, ?int $supplierId = null): array
    {
        $installments = FinancingInstallment::query()
            ->with('financing')
            ->whereBetween('charge_month', [$fromMonth->startOfMonth()->toDateString(), $toMonth->startOfMonth()->toDateString()])
            ->when($supplierId !== null, fn ($query) => $query->whereHas('financing', fn ($financing) => $financing->where('supplier_id', $supplierId)))
            ->get();

        $charges = [];

        foreach ($installments as $installment) {
            $financing = $installment->financing;
            $vehicle = $financing->vehicle_id;
            $charges[$vehicle] ??= ['leasing' => Money::zero(), 'credit' => Money::zero()];

            if ($financing->type === FinancingType::Credit) {
                $charges[$vehicle]['credit'] = $charges[$vehicle]['credit']->plus($installment->interest_amount ?? Money::zero());
            } else {
                $charges[$vehicle]['leasing'] = $charges[$vehicle]['leasing']->plus($installment->amount_excl_tax);
            }
        }

        return $charges;
    }

    /**
     * @return array<int, Money> charges par véhicule
     */
    public function forMonth(CarbonImmutable $month): array
    {
        $installments = FinancingInstallment::query()
            ->with('financing')
            ->where('charge_month', $month->startOfMonth()->toDateString())
            ->get();

        $charges = [];

        foreach ($installments as $installment) {
            $financing = $installment->financing;
            $amount = $financing->type === FinancingType::Credit
                ? ($installment->interest_amount ?? Money::zero())
                : $installment->amount_excl_tax;

            $charges[$financing->vehicle_id] = ($charges[$financing->vehicle_id] ?? Money::zero())->plus($amount);
        }

        return $charges;
    }
}
