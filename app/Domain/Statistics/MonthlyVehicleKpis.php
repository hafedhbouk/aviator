<?php

declare(strict_types=1);

namespace App\Domain\Statistics;

use App\Domain\Fleet\Financing\FinancingCharges;
use App\Domain\Maintenance\Immobilisations;
use App\Enums\ContractStatus;
use App\Enums\ExpenseStatus;
use App\Enums\FinancingMode;
use App\Enums\FinancingType;
use App\Enums\InvoiceStatus;
use App\Enums\InvoiceType;
use App\Models\KpiMonthlyVehicle;
use App\Models\Vehicle;
use App\Models\VehicleFinancing;
use App\Settings\StatisticsSettings;
use App\Support\Money\Money;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

/**
 * Agrégat mensuel des statistiques par véhicule (phase 9, D79 à D82) : une ligne de
 * `kpi_monthly_vehicle` par véhicule et par mois (heure de Tunis), reconstruite depuis
 * les documents, jamais saisie. Les écrans ne calculent rien : ils lisent ces lignes.
 *
 * - CA HT (D80, I-06) : factures et factures complémentaires numérotées, non annulées,
 *   au mois de leur validation, véhicule du contrat ; moins les avoirs au mois de leur
 *   validation. Même base que le journal des ventes ; le timbre n'est pas dans le HT.
 * - Charges (D81, I-01, I-02) : dépenses HT non annulées au mois d'imputation ;
 *   assurance et vignette liées à un document daté réparties au prorata des jours de
 *   couverture (Q58, réglage `stats.spread_annual_costs`) ; financements par
 *   FinancingCharges (leasing HT, crédit : intérêts, Q59) ; apport du leasing réparti sur
 *   ses mensualités et prix d'achat (comptant ou crédit) réparti sur la durée de détention
 *   prévue, sinon `stats.default_holding_months` (Q19) : ces deux dernières sont une
 *   estimation de gestion (KpiMonthlyVehicle::ESTIMATED_CHARGES).
 * - Jours (D82) : au parc = du jour d'acquisition à la veille de la sortie, jusqu'à
 *   aujourd'hui ; immobilisés = jours entamés en maintenance ou indisponible (D78) ;
 *   disponibles = au parc moins immobilisés ; loués = jours calendaires entamés d'un
 *   contrat parti, jusqu'au retour ou à maintenant.
 * - Kilomètres : du relevé de départ du premier relevé du mois au dernier relevé du mois
 *   (chaîne du kilométrage, corrections comprises), jamais négatif.
 *
 * Seul dossier autorisé au SQL d'agrégation : le calcul porte sur toutes les agences
 * (tâche système) ; la portée d'agence s'applique à la lecture (BelongsToAgency).
 */
final class MonthlyVehicleKpis
{
    public const TABLE = 'kpi_monthly_vehicle';

    /** Nature de dépense → colonne de charge (RG-17 : une charge comptée une fois). */
    public const NATURE_COLUMNS = [
        'repair' => 'charge_repair',
        'parts' => 'charge_repair',
        'maintenance' => 'charge_maintenance',
        'technical_inspection' => 'charge_inspection',
        'insurance' => 'charge_insurance',
        'road_tax' => 'charge_road_tax',
        'fuel' => 'charge_fuel',
        'toll' => 'charge_other',
        'conveyance' => 'charge_other',
        'uncovered_incident' => 'charge_uninsured_claim',
        'other' => 'charge_other',
    ];

    /** Natures réparties sur la période de couverture de leur document (Q58). */
    public const SPREAD_NATURES = ['insurance', 'road_tax'];

    public function __construct(
        private readonly FinancingCharges $financing,
        private readonly Immobilisations $immobilisations,
    ) {}

    /**
     * Recalcule tout un mois pour tous les véhicules ; retourne le nombre de lignes écrites.
     * Idempotent : relancé sur les mêmes documents, il écrit les mêmes valeurs.
     */
    public function compute(CarbonInterface $month): int
    {
        $from = self::monthStart($month);
        $to = $from->addMonthNoOverflow();
        $now = CarbonImmutable::now();

        $vehicles = Vehicle::query()->withoutGlobalScopes()
            ->get(['id', 'agency_id', 'vehicle_category_id', 'acquired_on', 'retired_on', 'created_at', 'purchase_amount', 'financing_mode', 'initial_contribution_amount', 'planned_holding_months'])
            ->keyBy('id');

        $rows = [];
        $row = function (int $vehicleId) use (&$rows): void {
            $rows[$vehicleId] ??= self::emptyRow();
        };
        $add = function (int $vehicleId, string $column, Money $amount) use (&$rows, $row): void {
            $row($vehicleId);
            $rows[$vehicleId][$column] = $rows[$vehicleId][$column]->plus($amount);
        };

        foreach ($this->revenue($from, $to) as $vehicleId => $amount) {
            $add($vehicleId, 'revenue_excl_tax', $amount);
        }

        foreach ($this->expenses($from, $to) as [$vehicleId, $column, $amount]) {
            $add($vehicleId, $column, $amount);
        }

        foreach ($this->financing->forMonths($from, $from) as $vehicleId => $charges) {
            $add($vehicleId, 'charge_leasing', $charges['leasing']);
            $add($vehicleId, 'charge_credit_interest', $charges['credit']);
        }

        foreach ($this->initialPayments($from, $vehicles->all()) as $vehicleId => $amount) {
            $add($vehicleId, 'charge_initial_payment', $amount);
        }

        foreach ($vehicles as $vehicle) {
            $share = self::purchaseShare($vehicle, $from);
            if ($share !== null) {
                $add($vehicle->id, 'charge_purchase', $share);
            }
        }

        // Jours au parc, immobilisés, disponibles.
        $immobilised = $this->immobilisedDays($from, $to, $now);
        foreach ($vehicles as $vehicle) {
            $fleetDays = self::fleetDays($vehicle, $from, $to, $now);
            if ($fleetDays === []) {
                continue;
            }
            $row($vehicle->id);
            $down = array_intersect_key($immobilised[$vehicle->id] ?? [], $fleetDays);
            $rows[$vehicle->id]['immobilised_days'] = count($down);
            $rows[$vehicle->id]['available_days'] = count($fleetDays) - count($down);
        }

        foreach ($this->rentals($from, $to, $now) as $vehicleId => [$days, $count]) {
            $row($vehicleId);
            $rows[$vehicleId]['rented_days'] = $days;
            $rows[$vehicleId]['contracts_count'] = $count;
        }

        foreach ($this->kilometres($from, $to) as $vehicleId => $km) {
            $row($vehicleId);
            $rows[$vehicleId]['km_driven'] = $km;
        }

        $computedAt = $now->toDateTimeString();
        $records = [];
        foreach ($rows as $vehicleId => $values) {
            $vehicle = $vehicles->get($vehicleId);
            if ($vehicle === null) {
                continue;
            }
            $record = [
                'vehicle_id' => $vehicleId,
                'agency_id' => $vehicle->agency_id,
                'vehicle_category_id' => $vehicle->vehicle_category_id,
                'month' => $from->toDateString(),
                'is_dirty' => false,
                'computed_at' => $computedAt,
                'created_at' => $computedAt,
                'updated_at' => $computedAt,
            ];
            foreach ($values as $column => $value) {
                $record[$column] = $value instanceof Money ? $value->toDecimalString() : $value;
            }
            $records[] = $record;
        }

        DB::transaction(function () use ($records, $from): void {
            // Lignes d'un véhicule qui n'a plus rien ce mois-ci (document annulé, date corrigée).
            DB::table(self::TABLE)->where('month', $from->toDateString())
                ->whereNotIn('vehicle_id', array_column($records, 'vehicle_id'))
                ->delete();

            foreach (array_chunk($records, 200) as $chunk) {
                DB::table(self::TABLE)->upsert($chunk, ['vehicle_id', 'month'], array_values(array_diff(array_keys($chunk[0]), ['vehicle_id', 'month', 'created_at'])));
            }
        });

        return count($records);
    }

    /**
     * Tâche de 02:30 (D79) : mois marqués à recalculer, plus le mois en cours et le précédent.
     *
     * @return list<string> mois recalculés (AAAA-MM-01)
     */
    public function recomputeDirty(): array
    {
        $current = self::monthStart(CarbonImmutable::now());
        $months = DB::table(self::TABLE)->where('is_dirty', true)->distinct()->orderBy('month')->pluck('month')
            ->map(fn ($month): string => CarbonImmutable::parse((string) $month)->toDateString())
            ->merge([$current->subMonthNoOverflow()->toDateString(), $current->toDateString()])
            ->filter(fn (string $month): bool => $month <= $current->toDateString())
            ->unique()->sort()->values()->all();

        foreach ($months as $month) {
            $this->compute(CarbonImmutable::parse($month));
        }

        return $months;
    }

    /**
     * Reconstruction complète (mise en service, contrôle) : chaque mois depuis la plus
     * ancienne acquisition, au plus `$maxMonths` mois en arrière.
     *
     * @return int mois recalculés
     */
    public function rebuild(int $maxMonths = 60): int
    {
        $current = self::monthStart(CarbonImmutable::now());
        $oldest = Vehicle::query()->withoutGlobalScopes()->min('acquired_on');
        $start = $oldest !== null ? self::monthStart(CarbonImmutable::parse((string) $oldest)) : $current;
        $limit = $current->subMonthsNoOverflow(max(0, $maxMonths - 1));
        $start = $start->max($limit);

        $count = 0;
        for ($month = $start; $month->lessThanOrEqualTo($current); $month = $month->addMonthNoOverflow()) {
            $this->compute($month);
            $count++;
        }

        DB::table(self::TABLE)->where('month', '<', $start->toDateString())->delete();

        return $count;
    }

    public static function monthStart(CarbonInterface $date): CarbonImmutable
    {
        return CarbonImmutable::instance($date)->timezone((string) config('app.timezone'))->startOfMonth();
    }

    /**
     * @return array<string, Money|int>
     */
    private static function emptyRow(): array
    {
        $row = ['revenue_excl_tax' => Money::zero()];
        foreach ([...KpiMonthlyVehicle::OPERATING_CHARGES, ...KpiMonthlyVehicle::ESTIMATED_CHARGES] as $column) {
            $row[$column] = Money::zero();
        }

        return $row + ['rented_days' => 0, 'available_days' => 0, 'immobilised_days' => 0, 'contracts_count' => 0, 'km_driven' => 0];
    }

    /**
     * CA HT net par véhicule (D80).
     *
     * @return array<int, Money>
     */
    private function revenue(CarbonImmutable $from, CarbonImmutable $to): array
    {
        $revenue = [];

        $invoices = DB::table('invoices as i')
            ->join('contracts as c', 'c.id', '=', 'i.contract_id')
            ->whereIn('i.type', [InvoiceType::Invoice->value, InvoiceType::Supplementary->value])
            ->whereNotNull('i.number')
            ->where('i.status', '<>', InvoiceStatus::Cancelled->value)
            ->where('i.validated_at', '>=', $from)->where('i.validated_at', '<', $to)
            ->groupBy('c.vehicle_id')
            ->selectRaw('c.vehicle_id, SUM(i.total_excl_tax_amount) AS total')
            ->get();

        foreach ($invoices as $line) {
            $revenue[(int) $line->vehicle_id] = Money::of((string) $line->total);
        }

        $creditNotes = DB::table('invoices as a')
            ->join('invoices as i', 'i.id', '=', 'a.credited_invoice_id')
            ->join('contracts as c', 'c.id', '=', 'i.contract_id')
            ->where('a.type', InvoiceType::CreditNote->value)
            ->whereNotNull('a.number')
            ->where('a.status', '<>', InvoiceStatus::Cancelled->value)
            ->where('a.validated_at', '>=', $from)->where('a.validated_at', '<', $to)
            ->groupBy('c.vehicle_id')
            ->selectRaw('c.vehicle_id, SUM(a.total_excl_tax_amount) AS total')
            ->get();

        foreach ($creditNotes as $line) {
            $vehicleId = (int) $line->vehicle_id;
            $revenue[$vehicleId] = ($revenue[$vehicleId] ?? Money::zero())->minus(Money::of((string) $line->total));
        }

        return $revenue;
    }

    /**
     * Dépenses HT du mois, par véhicule et par colonne (D81).
     *
     * @return list<array{int, string, Money}>
     */
    private function expenses(CarbonImmutable $from, CarbonImmutable $to): array
    {
        $spread = (bool) app(StatisticsSettings::class)->spread_annual_costs;
        $lines = [];

        $base = fn (): Builder => DB::table('expenses as e')
            ->leftJoin('vehicle_documents as d', 'd.id', '=', 'e.vehicle_document_id')
            ->whereNotNull('e.vehicle_id')
            ->where('e.status', '<>', ExpenseStatus::Cancelled->value);

        $spreadable = function (Builder $query): void {
            $query->whereIn('e.nature', self::SPREAD_NATURES)
                ->whereNotNull('d.valid_from')->whereNotNull('d.valid_until')
                ->whereColumn('d.valid_until', '>=', 'd.valid_from');
        };

        $monthly = $base()
            ->where('e.charge_month', $from->toDateString())
            ->when($spread, fn (Builder $query) => $query->whereNot($spreadable))
            ->groupBy('e.vehicle_id', 'e.nature')
            ->selectRaw('e.vehicle_id, e.nature, SUM(e.amount_excl_tax) AS total')
            ->get();

        foreach ($monthly as $line) {
            $lines[] = [(int) $line->vehicle_id, self::NATURE_COLUMNS[(string) $line->nature] ?? 'charge_other', Money::of((string) $line->total)];
        }

        if (! $spread) {
            return $lines;
        }

        $covered = $base()
            ->where($spreadable)
            ->where('d.valid_from', '<', $to->toDateString())
            ->where('d.valid_until', '>=', $from->toDateString())
            ->get(['e.vehicle_id', 'e.nature', 'e.amount_excl_tax', 'd.valid_from', 'd.valid_until']);

        foreach ($covered as $line) {
            $share = self::coverageShare(
                Money::of((string) $line->amount_excl_tax),
                CarbonImmutable::parse((string) $line->valid_from),
                CarbonImmutable::parse((string) $line->valid_until),
                $from,
            );
            $lines[] = [(int) $line->vehicle_id, self::NATURE_COLUMNS[(string) $line->nature], $share];
        }

        return $lines;
    }

    /**
     * Part d'un montant couvrant [début, fin] (jours inclus) qui revient au mois : prorata
     * des jours, arrondi par cumul, pour que la somme des parts redonne le montant exact.
     */
    public static function coverageShare(Money $amount, CarbonImmutable $validFrom, CarbonImmutable $validUntil, CarbonImmutable $month): Money
    {
        $start = $validFrom->startOfDay();
        $endExclusive = $validUntil->startOfDay()->addDay();
        $total = (int) $start->diffInDays($endExclusive);
        $monthStart = $month->startOfDay()->max($start);
        $monthEnd = $month->addMonthNoOverflow()->startOfDay()->min($endExclusive);

        if ($total <= 0 || ! $monthEnd->greaterThan($monthStart)) {
            return Money::zero();
        }

        $before = (int) $start->diffInDays($monthStart);
        $through = (int) $start->diffInDays($monthEnd);
        $millimes = BigDecimal::of((string) $amount->toMillimes());
        $cumulative = fn (int $days): BigDecimal => $millimes->multipliedBy($days)->dividedBy($total, 0, RoundingMode::HalfUp);

        return Money::ofMillimes((string) $cumulative($through)->minus($cumulative($before)));
    }

    /**
     * Apport initial des leasings, réparti également sur leurs mensualités (D81).
     *
     * @param  array<int, Vehicle>  $vehicles
     * @return array<int, Money>
     */
    private function initialPayments(CarbonImmutable $month, array $vehicles): array
    {
        $shares = [];

        $financings = VehicleFinancing::query()->withoutGlobalScopes()
            ->where('type', FinancingType::Leasing->value)
            ->get(['id', 'vehicle_id', 'first_due_on', 'installments_count', 'initial_payment_amount']);

        foreach ($financings as $financing) {
            $share = self::initialPaymentShare($financing, $vehicles[$financing->vehicle_id] ?? null, $month);
            if ($share !== null) {
                $shares[$financing->vehicle_id] = ($shares[$financing->vehicle_id] ?? Money::zero())->plus($share);
            }
        }

        return $shares;
    }

    /**
     * Apport initial d'un leasing (montant du financement, sinon apport saisi sur le
     * véhicule en leasing) : montant et nombre de mois de répartition, null sans apport.
     *
     * @return array{amount: Money, start: CarbonImmutable, months: int}|null
     */
    public static function initialPaymentBasis(VehicleFinancing $financing, ?Vehicle $vehicle): ?array
    {
        $amount = $financing->initial_payment_amount;
        if ($amount === null && $vehicle?->financing_mode === FinancingMode::Leasing) {
            $amount = $vehicle->initial_contribution_amount;
        }

        return $amount === null || ! $amount->isPositive()
            ? null
            : ['amount' => $amount, 'start' => self::monthStart($financing->first_due_on), 'months' => (int) $financing->installments_count];
    }

    /** Part du mois de l'apport initial d'un leasing (D81), null hors de sa répartition. */
    public static function initialPaymentShare(VehicleFinancing $financing, ?Vehicle $vehicle, CarbonImmutable $month): ?Money
    {
        $basis = self::initialPaymentBasis($financing, $vehicle);

        return $basis === null ? null : self::linearShare($basis['amount'], $basis['start'], $basis['months'], $month);
    }

    /**
     * Prix d'achat d'un véhicule acheté (comptant ou à crédit) et durée de répartition :
     * détention prévue, sinon `stats.default_holding_months` (Q19) ; null sans prix.
     *
     * @return array{amount: Money, start: CarbonImmutable, months: int, default_months: bool}|null
     */
    public static function purchaseBasis(Vehicle $vehicle): ?array
    {
        if (! in_array($vehicle->financing_mode, [FinancingMode::Cash, FinancingMode::Credit], true)
            || $vehicle->purchase_amount === null || ! $vehicle->purchase_amount->isPositive() || $vehicle->acquired_on === null) {
            return null;
        }

        $default = $vehicle->planned_holding_months === null;
        $months = $vehicle->planned_holding_months ?? (int) app(StatisticsSettings::class)->default_holding_months;

        return ['amount' => $vehicle->purchase_amount, 'start' => self::monthStart($vehicle->acquired_on), 'months' => (int) $months, 'default_months' => $default];
    }

    /** Part du mois du prix d'achat d'un véhicule acheté (Q19), null hors de sa répartition. */
    public static function purchaseShare(Vehicle $vehicle, CarbonImmutable $month): ?Money
    {
        $basis = self::purchaseBasis($vehicle);

        return $basis === null ? null : self::linearShare($basis['amount'], $basis['start'], $basis['months'], $month);
    }

    /**
     * Part mensuelle d'un montant réparti également sur `$months` mois à partir du mois de
     * `$start` (millimes restants sur les premiers mois) ; null hors de la période.
     */
    public static function linearShare(?Money $amount, ?CarbonInterface $start, int $months, CarbonImmutable $month): ?Money
    {
        if ($amount === null || ! $amount->isPositive() || $start === null || $months < 1) {
            return null;
        }

        $first = self::monthStart($start);
        $index = (int) $first->diffInMonths($month, false);

        if ($month->lessThan($first) || $index >= $months) {
            return null;
        }

        return $amount->allocate($months)[$index];
    }

    /**
     * Jours du mois où le véhicule est au parc, jusqu'à aujourd'hui inclus.
     *
     * @return array<string, true>
     */
    private static function fleetDays(Vehicle $vehicle, CarbonImmutable $from, CarbonImmutable $to, CarbonImmutable $now): array
    {
        $timezone = (string) config('app.timezone');
        $in = CarbonImmutable::instance($vehicle->acquired_on ?? $vehicle->created_at)->timezone($timezone)->startOfDay();
        $out = $vehicle->retired_on !== null ? CarbonImmutable::instance($vehicle->retired_on)->timezone($timezone)->startOfDay() : null;
        $end = $to->min($now->timezone($timezone)->startOfDay()->addDay());
        if ($out !== null) {
            $end = $end->min($out);
        }

        return self::days($from->max($in), $end);
    }

    /**
     * Jours entamés d'immobilisation (D78), par véhicule.
     *
     * @return array<int, array<string, true>>
     */
    private function immobilisedDays(CarbonImmutable $from, CarbonImmutable $to, CarbonImmutable $now): array
    {
        $days = [];

        foreach ($this->immobilisations->between($from, $to) as $period) {
            $end = ($period->endsAt ?? $now)->min($to);
            $days[$period->vehicleId] = ($days[$period->vehicleId] ?? []) + self::startedDays($period->startsAt->max($from), $end);
        }

        return $days;
    }

    /**
     * Jours loués (jours calendaires entamés, sans double compte entre deux contrats) et
     * contrats partis dans le mois, par véhicule.
     *
     * @return array<int, array{int, int}>
     */
    private function rentals(CarbonImmutable $from, CarbonImmutable $to, CarbonImmutable $now): array
    {
        $contracts = DB::table('contracts')
            ->whereNotNull('departed_at')
            ->where('status', '<>', ContractStatus::Cancelled->value)
            ->where('departed_at', '<', $to)
            ->where(fn (Builder $query) => $query->whereNull('returned_at')->orWhere('returned_at', '>', $from))
            ->get(['vehicle_id', 'departed_at', 'returned_at']);

        $days = [];
        $counts = [];

        foreach ($contracts as $contract) {
            $vehicleId = (int) $contract->vehicle_id;
            $departed = CarbonImmutable::parse((string) $contract->departed_at);
            $returned = $contract->returned_at !== null ? CarbonImmutable::parse((string) $contract->returned_at) : $now;

            $days[$vehicleId] = ($days[$vehicleId] ?? []) + self::startedDays($departed->max($from), $returned->min($to));

            if ($departed->greaterThanOrEqualTo($from)) {
                $counts[$vehicleId] = ($counts[$vehicleId] ?? 0) + 1;
            }
        }

        $result = [];
        foreach (array_unique([...array_keys($days), ...array_keys($counts)]) as $vehicleId) {
            $result[$vehicleId] = [count($days[$vehicleId] ?? []), $counts[$vehicleId] ?? 0];
        }

        return $result;
    }

    /**
     * Kilomètres parcourus dans le mois, par véhicule.
     *
     * @return array<int, int>
     */
    private function kilometres(CarbonImmutable $from, CarbonImmutable $to): array
    {
        $logs = DB::table('vehicle_mileage_logs')
            ->where('recorded_at', '>=', $from)->where('recorded_at', '<', $to)
            ->orderBy('vehicle_id')->orderBy('recorded_at')->orderBy('id')
            ->get(['vehicle_id', 'previous_mileage', 'mileage']);

        $start = [];
        $end = [];
        foreach ($logs as $log) {
            $start[(int) $log->vehicle_id] ??= (int) $log->previous_mileage;
            $end[(int) $log->vehicle_id] = (int) $log->mileage;
        }

        $km = [];
        foreach ($end as $vehicleId => $mileage) {
            $km[$vehicleId] = max(0, $mileage - $start[$vehicleId]);
        }

        return $km;
    }

    /**
     * Jours calendaires (Tunis) de [début, fin[.
     *
     * @return array<string, true>
     */
    private static function days(CarbonImmutable $start, CarbonImmutable $endExclusive): array
    {
        $days = [];
        for ($day = $start->startOfDay(); $day->lessThan($endExclusive); $day = $day->addDay()) {
            $days[$day->toDateString()] = true;
        }

        return $days;
    }

    /**
     * Jours calendaires entamés par l'intervalle [début, fin[.
     *
     * @return array<string, true>
     */
    private static function startedDays(CarbonImmutable $start, CarbonImmutable $end): array
    {
        if (! $end->greaterThan($start)) {
            return [];
        }

        $timezone = (string) config('app.timezone');

        return self::days($start->timezone($timezone)->startOfDay(), $end->timezone($timezone));
    }
}
