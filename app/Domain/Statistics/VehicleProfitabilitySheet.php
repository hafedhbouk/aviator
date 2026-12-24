<?php

declare(strict_types=1);

namespace App\Domain\Statistics;

use App\Enums\ExpenseStatus;
use App\Enums\FinancingType;
use App\Enums\InvoiceStatus;
use App\Enums\InvoiceType;
use App\Models\Expense;
use App\Models\FinancingInstallment;
use App\Models\Invoice;
use App\Models\KpiMonthlyVehicle;
use App\Models\User;
use App\Models\Vehicle;
use App\Models\VehicleFinancing;
use App\Settings\StatisticsSettings;
use App\Support\Money\Money;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Builder;

/**
 * Rentabilité d'un véhicule sur sa fiche (avenant « Évolutions du parc », lot E1) : mêmes
 * chiffres que l'onglet « Rentabilité » des statistiques, lus dans l'agrégat
 * `kpi_monthly_vehicle`, et détail d'un mois reconstruit depuis les documents avec les
 * règles de MonthlyVehicleKpis (D80, D81, Q19, Q58). Estimation de gestion, pas un
 * résultat comptable. Réservé aux utilisateurs qui voient la rentabilité des statistiques.
 */
final class VehicleProfitabilitySheet
{
    /** Mois montrés dans l'onglet « Charges et rentabilité ». */
    public const MONTHS = 24;

    public function __construct(private readonly Profitability $profitability) {}

    /** Mêmes droits que l'onglet « Rentabilité » des statistiques (super admin, admin). */
    public static function visibleTo(?User $user): bool
    {
        return $user instanceof User && StatisticsTab::Profitability->allows($user);
    }

    /**
     * Les 12 mois qui finissent avec le mois en cours (ou `$end`).
     *
     * @return array{row: ?VehicleProfitability, utilisation: ?string, filter: StatisticsFilter, computed_at: ?CarbonImmutable}
     */
    public function twelveMonths(Vehicle $vehicle, ?CarbonInterface $end = null): array
    {
        $filter = StatisticsFilter::twelveMonths($end, vehicleId: $vehicle->id);
        $lines = $filter->kpiQuery()->get(['rented_days', 'available_days', 'computed_at']);

        return [
            'row' => $this->profitability->ranking($filter)[0] ?? null,
            'utilisation' => Ratios::percent((int) $lines->sum('rented_days'), (int) $lines->sum('available_days')),
            'filter' => $filter,
            'computed_at' => $lines->max('computed_at'),
        ];
    }

    /**
     * Mois par mois, du plus récent au plus ancien, sur `$count` mois finissant avec le mois
     * en cours (ou `$end`) : un mois sans ligne dans l'agrégat est absent.
     *
     * @return list<array{month: CarbonImmutable, revenue: Money, operating: Money, estimated: Money, margin: Money, rented_days: int, km: int}>
     */
    public function months(Vehicle $vehicle, int $count = self::MONTHS, ?CarbonInterface $end = null): array
    {
        $last = MonthlyVehicleKpis::monthStart($end ?? CarbonImmutable::now());
        $filter = new StatisticsFilter($last->subMonthsNoOverflow($count - 1), $last, vehicleId: $vehicle->id);

        return $filter->kpiQuery()->orderByDesc('month')->get()
            ->map(fn (KpiMonthlyVehicle $line): array => self::monthRow($line))
            ->values()->all();
    }

    /**
     * Un emplacement par mois, du plus ancien au plus récent, pour le graphique : marge du
     * mois, ou null si l'agrégat n'a pas de ligne pour ce mois.
     *
     * @param  list<array{month: CarbonImmutable, margin: Money}>  $months  sortie de months()
     * @return list<array{month: CarbonImmutable, margin: ?Money}>
     */
    public static function monthSlots(array $months, int $count = self::MONTHS, ?CarbonInterface $end = null): array
    {
        $byMonth = [];
        foreach ($months as $row) {
            $byMonth[$row['month']->toDateString()] = $row['margin'];
        }

        $first = MonthlyVehicleKpis::monthStart($end ?? CarbonImmutable::now())->subMonthsNoOverflow($count - 1);
        $slots = [];
        for ($index = 0; $index < $count; $index++) {
            $month = $first->addMonthsNoOverflow($index);
            $slots[] = ['month' => $month, 'margin' => $byMonth[$month->toDateString()] ?? null];
        }

        return $slots;
    }

    /**
     * Chiffres d'une ligne de l'agrégat : charges réelles, estimées, marge.
     *
     * @return array{month: CarbonImmutable, revenue: Money, operating: Money, estimated: Money, margin: Money, rented_days: int, km: int}
     */
    public static function monthRow(KpiMonthlyVehicle $line): array
    {
        $sum = fn (array $columns): Money => array_reduce($columns, fn (Money $total, string $column): Money => $total->plus($line->{$column}), Money::zero());
        $operating = $sum(KpiMonthlyVehicle::OPERATING_CHARGES);
        $estimated = $sum(KpiMonthlyVehicle::ESTIMATED_CHARGES);

        return [
            'month' => $line->month,
            'revenue' => $line->revenue_excl_tax,
            'operating' => $operating,
            'estimated' => $estimated,
            'margin' => $line->revenue_excl_tax->minus($operating)->minus($estimated),
            'rented_days' => $line->rented_days,
            'km' => $line->km_driven,
        ];
    }

    /**
     * Détail d'un mois : documents qui composent le CA HT et les charges de l'agrégat.
     *
     * @return array{month: CarbonImmutable, revenue: list<array{date: ?CarbonImmutable, label: string, reference: ?string, amount: Money}>, operating: list<array{date: ?CarbonImmutable, label: string, reference: ?string, amount: Money}>, estimated: list<array{date: ?CarbonImmutable, label: string, reference: ?string, amount: Money}>, totals: array{revenue: Money, operating: Money, estimated: Money, margin: Money}}
     */
    public function monthDetail(Vehicle $vehicle, CarbonInterface $month): array
    {
        $from = MonthlyVehicleKpis::monthStart($month);
        $revenue = $this->revenueLines($vehicle, $from);
        $operating = [...$this->expenseLines($vehicle, $from), ...$this->financingLines($vehicle, $from)];
        $estimated = $this->estimatedLines($vehicle, $from);
        $total = fn (array $lines): Money => array_reduce($lines, fn (Money $sum, array $line): Money => $sum->plus($line['amount']), Money::zero());

        return [
            'month' => $from,
            'revenue' => $revenue,
            'operating' => $operating,
            'estimated' => $estimated,
            'totals' => [
                'revenue' => $total($revenue),
                'operating' => $total($operating),
                'estimated' => $total($estimated),
                'margin' => $total($revenue)->minus($total($operating))->minus($total($estimated)),
            ],
        ];
    }

    /**
     * Factures et factures complémentaires numérotées, non annulées, validées dans le mois ;
     * avoirs validés dans le mois, en négatif (D80).
     *
     * @return list<array{date: ?CarbonImmutable, label: string, reference: ?string, amount: Money}>
     */
    private function revenueLines(Vehicle $vehicle, CarbonImmutable $from): array
    {
        $to = $from->addMonthNoOverflow();
        $invoices = self::numberedInMonth($from, $to)
            ->whereIn('type', [InvoiceType::Invoice->value, InvoiceType::Supplementary->value])
            ->whereHas('contract', fn (Builder $contract) => $contract->where('vehicle_id', $vehicle->id))
            ->with('contract')->orderBy('validated_at')->get();

        $credits = self::numberedInMonth($from, $to)
            ->where('type', InvoiceType::CreditNote->value)
            ->whereHas('creditedInvoice.contract', fn (Builder $contract) => $contract->where('vehicle_id', $vehicle->id))
            ->with('creditedInvoice')->orderBy('validated_at')->get();

        $lines = [];
        foreach ($invoices as $invoice) {
            $lines[] = [
                'date' => $invoice->validated_at,
                'label' => ($invoice->type === InvoiceType::Supplementary ? 'Facture complémentaire' : 'Facture').' · contrat '.($invoice->contract->number ?? '—'),
                'reference' => $invoice->number,
                'amount' => $invoice->total_excl_tax_amount,
            ];
        }

        foreach ($credits as $credit) {
            $lines[] = [
                'date' => $credit->validated_at,
                'label' => 'Avoir sur la facture '.($credit->creditedInvoice->number ?? '—'),
                'reference' => $credit->number,
                'amount' => $credit->total_excl_tax_amount->negated(),
            ];
        }

        return $lines;
    }

    /**
     * Documents numérotés, non annulés, validés dans le mois.
     *
     * @return Builder<Invoice>
     */
    private static function numberedInMonth(CarbonImmutable $from, CarbonImmutable $to): Builder
    {
        return Invoice::query()->whereNotNull('number')
            ->where('status', '<>', InvoiceStatus::Cancelled->value)
            ->where('validated_at', '>=', $from)->where('validated_at', '<', $to);
    }

    /**
     * Dépenses HT non annulées imputées au mois ; assurance et vignette liées à un document
     * daté : part du mois au prorata des jours de couverture, si le réglage le demande (Q58).
     *
     * @return list<array{date: ?CarbonImmutable, label: string, reference: ?string, amount: Money}>
     */
    private function expenseLines(Vehicle $vehicle, CarbonImmutable $from): array
    {
        $spread = (bool) app(StatisticsSettings::class)->spread_annual_costs;
        $expenses = Expense::query()
            ->where('vehicle_id', $vehicle->id)
            ->where('status', '<>', ExpenseStatus::Cancelled->value)
            ->with(['vehicleDocument', 'supplier'])
            ->orderBy('spent_on')->orderBy('id')->get();

        $lines = [];
        foreach ($expenses as $expense) {
            $document = $expense->vehicleDocument;
            $spreadable = $spread
                && in_array($expense->nature->value, MonthlyVehicleKpis::SPREAD_NATURES, true)
                && $document?->valid_from !== null && $document->valid_until !== null
                && ! $document->valid_until->lessThan($document->valid_from);

            $label = $expense->nature->label().($expense->supplier !== null ? ' · '.$expense->supplier->name : '');

            if ($spreadable) {
                $share = MonthlyVehicleKpis::coverageShare(
                    $expense->amount_excl_tax,
                    CarbonImmutable::instance($document->valid_from),
                    CarbonImmutable::instance($document->valid_until),
                    $from,
                );
                if (! $share->isZero()) {
                    $lines[] = ['date' => $expense->spent_on, 'label' => $label.' · part du mois (couverture du '.$document->valid_from->format('d/m/Y').' au '.$document->valid_until->format('d/m/Y').')', 'reference' => $expense->document_number, 'amount' => $share];
                }

                continue;
            }

            if ($expense->charge_month->equalTo($from)) {
                $lines[] = ['date' => $expense->spent_on, 'label' => $label, 'reference' => $expense->document_number, 'amount' => $expense->amount_excl_tax];
            }
        }

        return $lines;
    }

    /**
     * Échéances de financement du mois : loyer HT du leasing, intérêts du crédit (Q57, Q59).
     *
     * @return list<array{date: ?CarbonImmutable, label: string, reference: ?string, amount: Money}>
     */
    private function financingLines(Vehicle $vehicle, CarbonImmutable $from): array
    {
        $installments = FinancingInstallment::query()
            ->with('financing')
            ->where('charge_month', $from->toDateString())
            ->whereHas('financing', fn (Builder $financing) => $financing->where('vehicle_id', $vehicle->id))
            ->orderBy('due_date')->get();

        $lines = [];
        foreach ($installments as $installment) {
            $credit = $installment->financing->type === FinancingType::Credit;
            $lines[] = [
                'date' => $installment->due_date,
                'label' => ($credit ? 'Intérêts du crédit' : 'Loyer de leasing HT').' · échéance n° '.$installment->sequence,
                'reference' => $installment->financing->reference,
                'amount' => $credit ? ($installment->interest_amount ?? Money::zero()) : $installment->amount_excl_tax,
            ];
        }

        return $lines;
    }

    /**
     * Charges estimées du mois : apport du leasing et prix d'achat répartis (Q19).
     *
     * @return list<array{date: ?CarbonImmutable, label: string, reference: ?string, amount: Money}>
     */
    private function estimatedLines(Vehicle $vehicle, CarbonImmutable $from): array
    {
        $lines = [];

        foreach (VehicleFinancing::query()->where('vehicle_id', $vehicle->id)->where('type', FinancingType::Leasing->value)->get() as $financing) {
            $share = MonthlyVehicleKpis::initialPaymentShare($financing, $vehicle, $from);
            if ($share !== null) {
                $lines[] = ['date' => null, 'label' => 'Apport du leasing réparti (estimation)', 'reference' => $financing->reference, 'amount' => $share];
            }
        }

        $purchase = MonthlyVehicleKpis::purchaseShare($vehicle, $from);
        if ($purchase !== null) {
            $lines[] = ['date' => null, 'label' => 'Prix d\'achat réparti (estimation)', 'reference' => null, 'amount' => $purchase];
        }

        return $lines;
    }
}
