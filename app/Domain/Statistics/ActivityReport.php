<?php

declare(strict_types=1);

namespace App\Domain\Statistics;

use App\Domain\Billing\Payments\UnpaidInvoices;
use App\Domain\Maintenance\Immobilisations;
use App\Enums\ContractStatus;
use App\Enums\ReservationStatus;
use App\Enums\UnavailabilityReason;
use App\Models\Agency;
use App\Models\Contract;
use App\Models\KpiMonthlyVehicle;
use App\Models\Reservation;
use App\Models\Vehicle;
use App\Models\VehicleCategory;
use App\Settings\StatisticsSettings;
use App\Support\Money\Money;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

/**
 * Activité du parc et des agences (I-11 à I-17, D82), onglet « Activité et agences » :
 * seul onglet ouvert à l'utilisateur d'agence, limité à ses agences par AgencyScope.
 *
 * - Utilisation (I-11) = jours loués ÷ jours disponibles ; revenu par jour disponible
 *   (I-12) = CA HT ÷ jours disponibles (agrégat).
 * - Prix moyen par jour et durée moyenne (I-13) : jours du devis des contrats partis dans
 *   la période (prix de la grille appliqué à chaque jour, avant remise), par catégorie et
 *   par saison du jour.
 * - Comparaison des agences (I-14) : CA, marge, utilisation, contrats ; impayés du jour.
 * - Immobilisation (I-15) : jours entamés par motif.
 * - Parc (I-16) : âge et kilométrage moyens, véhicules au seuil de renouvellement (seuils
 *   vides : aucun signalé, Q62).
 * - Réservations (I-17) : créées dans la période, hors brouillons ; conversion, annulation,
 *   expiration, à venir, délai moyen entre la création et le départ prévu.
 */
final class ActivityReport
{
    public const NO_SEASON = 'Hors saison';

    public function __construct(
        private readonly Immobilisations $immobilisations,
        private readonly UnpaidInvoices $unpaid,
    ) {}

    /**
     * Tuiles : utilisation, revenu par jour disponible, prix moyen, durée moyenne, immobilisation.
     *
     * @return array{rented_days: int, available_days: int, immobilised_days: int, revenue: Money, utilisation: ?string, revenue_per_available_day: ?Money, average_daily_price: ?Money, average_duration: ?string, contracts: int}
     */
    public function summary(StatisticsFilter $filter): array
    {
        $sums = self::kpiSums($filter->kpiQuery()->get()->all());
        $rentals = $this->rentals($filter);
        $all = self::priceAndDuration($rentals);

        return [
            'rented_days' => $sums['rented_days'],
            'available_days' => $sums['available_days'],
            'immobilised_days' => $sums['immobilised_days'],
            'revenue' => $sums['revenue'],
            'utilisation' => Ratios::percent($sums['rented_days'], $sums['available_days']),
            'revenue_per_available_day' => Ratios::amountPer($sums['revenue'], $sums['available_days']),
            'average_daily_price' => $all['price'],
            'average_duration' => $all['duration'],
            'contracts' => $sums['contracts'],
        ];
    }

    /**
     * Comparaison des agences (I-14), dans l'ordre des codes d'agence.
     *
     * @return list<array{agency: Agency, revenue: Money, margin: Money, utilisation: ?string, revenue_per_available_day: ?Money, contracts: int, unpaid: Money}>
     */
    public function byAgency(StatisticsFilter $filter): array
    {
        $lines = collect($filter->kpiQuery()->get()->all())->groupBy('agency_id');
        $unpaid = [];
        foreach ($this->unpaid->list() as $row) {
            $agencyId = $row['invoice']->agency_id;
            $unpaid[$agencyId] = ($unpaid[$agencyId] ?? Money::zero())->plus($row['remaining']);
        }

        $agencies = Agency::query()
            ->when($filter->agencyId !== null, fn (Builder $query) => $query->whereKey($filter->agencyId))
            ->whereIn('id', $lines->keys()->merge(array_keys($unpaid))->unique()->all())
            ->orderBy('code')->get();

        $rows = [];
        foreach ($agencies as $agency) {
            $sums = self::kpiSums($lines->get($agency->id)?->all() ?? []);
            $rows[] = [
                'agency' => $agency,
                'revenue' => $sums['revenue'],
                'margin' => $sums['revenue']->minus($sums['charges']),
                'utilisation' => Ratios::percent($sums['rented_days'], $sums['available_days']),
                'revenue_per_available_day' => Ratios::amountPer($sums['revenue'], $sums['available_days']),
                'contracts' => $sums['contracts'],
                'unpaid' => $unpaid[$agency->id] ?? Money::zero(),
            ];
        }

        return $rows;
    }

    /**
     * Prix moyen, durée moyenne, utilisation et revenu par jour disponible par catégorie (I-13).
     *
     * @return list<array{category: VehicleCategory, average_daily_price: ?Money, average_duration: ?string, utilisation: ?string, revenue_per_available_day: ?Money}>
     */
    public function byCategory(StatisticsFilter $filter): array
    {
        $lines = collect($filter->kpiQuery()->get()->all())->groupBy('vehicle_category_id');
        $rentals = collect($this->rentals($filter))->groupBy(fn (Contract $contract): int => $contract->vehicle_category_id);

        $categories = VehicleCategory::query()
            ->whereIn('id', $lines->keys()->merge($rentals->keys())->filter()->unique()->all())
            ->orderBy('name')->get();

        $rows = [];
        foreach ($categories as $category) {
            $sums = self::kpiSums($lines->get($category->id)?->all() ?? []);
            $prices = self::priceAndDuration($rentals->get($category->id)?->all() ?? []);
            $rows[] = [
                'category' => $category,
                'average_daily_price' => $prices['price'],
                'average_duration' => $prices['duration'],
                'utilisation' => Ratios::percent($sums['rented_days'], $sums['available_days']),
                'revenue_per_available_day' => Ratios::amountPer($sums['revenue'], $sums['available_days']),
            ];
        }

        return $rows;
    }

    /**
     * Prix moyen par jour selon la saison de chaque jour (I-13), et durée moyenne des
     * contrats selon la saison de leur premier jour.
     *
     * @return list<array{season: string, days: int, average_daily_price: ?Money, contracts: int, average_duration: ?string}>
     */
    public function bySeason(StatisticsFilter $filter): array
    {
        $seasons = [];
        $row = function (?string $season) use (&$seasons): string {
            $name = $season !== null && $season !== '' ? $season : self::NO_SEASON;
            $seasons[$name] ??= ['days' => 0, 'amount' => Money::zero(), 'contracts' => 0, 'contract_days' => 0];

            return $name;
        };

        foreach ($this->rentals($filter) as $contract) {
            $days = self::quoteDays($contract);
            if ($days === []) {
                continue;
            }

            $first = $row($days[0]['season']);
            $seasons[$first]['contracts']++;
            $seasons[$first]['contract_days'] += count($days);

            foreach ($days as $day) {
                $name = $row($day['season']);
                $seasons[$name]['days']++;
                $seasons[$name]['amount'] = $seasons[$name]['amount']->plus($day['amount']);
            }
        }

        ksort($seasons);
        $rows = [];
        foreach ($seasons as $name => $values) {
            $rows[] = [
                'season' => $name,
                'days' => $values['days'],
                'average_daily_price' => Ratios::amountPer($values['amount'], $values['days']),
                'contracts' => $values['contracts'],
                'average_duration' => self::average($values['contract_days'], $values['contracts']),
            ];
        }

        return $rows;
    }

    /**
     * Jours d'immobilisation par motif (I-15), jours entamés, sur la période (jusqu'à maintenant).
     *
     * @return array<string, int> par motif (UnavailabilityReason), dans l'ordre de l'énumération
     */
    public function immobilisationsByReason(StatisticsFilter $filter): array
    {
        $vehicleIds = $this->vehicles($filter)->pluck('id')->all();
        $totals = [];
        foreach (UnavailabilityReason::cases() as $reason) {
            $totals[$reason->value] = 0;
        }

        if ($vehicleIds === []) {
            return $totals;
        }

        $now = CarbonImmutable::now();
        $to = $filter->to->addMonthNoOverflow()->min($now);
        $days = [];

        foreach ($this->immobilisations->between($filter->from, $to, $vehicleIds) as $period) {
            $end = ($period->endsAt ?? $now)->min($to);
            $start = $period->startsAt->max($filter->from)->timezone((string) config('app.timezone'))->startOfDay();
            for ($day = $start; $day->lessThan($end); $day = $day->addDay()) {
                // Un jour compte une fois par véhicule et par motif.
                $days[$period->reason->value][$period->vehicleId.'|'.$day->toDateString()] = true;
            }
        }

        foreach ($days as $reason => $set) {
            $totals[$reason] = count($set);
        }

        return $totals;
    }

    /**
     * Âge et kilométrage du parc au jour dit (I-16) ; véhicules au seuil de renouvellement.
     *
     * @return array{vehicles: int, average_age_months: ?string, average_mileage: ?int, renewal: list<array{vehicle: Vehicle, age_months: int|null, mileage: int, reasons: list<string>}>, thresholds_set: bool}
     */
    public function fleet(StatisticsFilter $filter, ?CarbonImmutable $today = null): array
    {
        $today = ($today ?? CarbonImmutable::today((string) config('app.timezone')))->startOfDay();
        $settings = app(StatisticsSettings::class);
        $ageLimit = $settings->renewal_age_months;
        $mileageLimit = $settings->renewal_mileage;

        $vehicles = $this->vehicles($filter)
            ->filter(fn (Vehicle $vehicle): bool => $vehicle->retired_on === null || $vehicle->retired_on->greaterThan($today))
            ->values();

        $ages = [];
        $renewal = [];
        foreach ($vehicles as $vehicle) {
            $age = $vehicle->acquired_on !== null ? (int) $vehicle->acquired_on->diffInMonths($today) : null;
            if ($age !== null) {
                $ages[] = $age;
            }

            $reasons = [];
            if ($ageLimit !== null && $age !== null && $age >= $ageLimit) {
                $reasons[] = 'âge';
            }
            if ($mileageLimit !== null && (int) $vehicle->mileage >= $mileageLimit) {
                $reasons[] = 'kilométrage';
            }
            if ($reasons !== []) {
                $renewal[] = ['vehicle' => $vehicle, 'age_months' => $age, 'mileage' => (int) $vehicle->mileage, 'reasons' => $reasons];
            }
        }

        $mileages = $vehicles->map(fn (Vehicle $vehicle): int => (int) $vehicle->mileage)->all();

        return [
            'vehicles' => $vehicles->count(),
            'average_age_months' => self::average(array_sum($ages), count($ages)),
            'average_mileage' => $mileages !== [] ? BigDecimal::of(array_sum($mileages))->dividedBy(count($mileages), 0, RoundingMode::HalfUp)->toInt() : null,
            'renewal' => $renewal,
            'thresholds_set' => $ageLimit !== null || $mileageLimit !== null,
        ];
    }

    /**
     * Réservations créées dans la période (I-17), hors brouillons.
     *
     * @return array{total: int, converted: int, cancelled: int, expired: int, upcoming: int, conversion: ?string, cancellation: ?string, expiration: ?string, average_lead_days: ?string}
     */
    public function reservations(StatisticsFilter $filter): array
    {
        $reservations = Reservation::query()
            ->where('status', '<>', ReservationStatus::Draft->value)
            ->where('created_at', '>=', $filter->from)->where('created_at', '<', $filter->to->addMonthNoOverflow())
            ->when($filter->agencyId !== null, fn (Builder $query) => $query->where('agency_id', $filter->agencyId))
            ->when($filter->categoryId !== null, fn (Builder $query) => $query->where('vehicle_category_id', $filter->categoryId))
            ->when($filter->vehicleId !== null, fn (Builder $query) => $query->where('vehicle_id', $filter->vehicleId))
            ->get(['id', 'status', 'created_at', 'starts_at']);

        $count = fn (array $statuses): int => $reservations->filter(fn (Reservation $reservation): bool => in_array($reservation->status, $statuses, true))->count();
        $total = $reservations->count();
        $converted = $count([ReservationStatus::Converted]);
        $cancelled = $count([ReservationStatus::Cancelled]);
        $expired = $count([ReservationStatus::Expired, ReservationStatus::NoShow]);

        $leadSeconds = $reservations->sum(fn (Reservation $reservation): int => max(0, (int) $reservation->created_at?->diffInSeconds($reservation->starts_at)));

        return [
            'total' => $total,
            'converted' => $converted,
            'cancelled' => $cancelled,
            'expired' => $expired,
            'upcoming' => $count([ReservationStatus::Pending, ReservationStatus::Confirmed]),
            'conversion' => Ratios::percent($converted, $total),
            'cancellation' => Ratios::percent($cancelled, $total),
            'expiration' => Ratios::percent($expired, $total),
            'average_lead_days' => $total > 0 ? (string) BigDecimal::of($leadSeconds)->dividedBy($total * 86_400, 1, RoundingMode::HalfUp) : null,
        ];
    }

    /**
     * Contrats partis dans la période, hors annulés, dans la portée de l'utilisateur.
     *
     * @return list<Contract>
     */
    private function rentals(StatisticsFilter $filter): array
    {
        return Contract::query()
            ->whereNotNull('departed_at')
            ->where('status', '<>', ContractStatus::Cancelled->value)
            ->where('departed_at', '>=', $filter->from)->where('departed_at', '<', $filter->to->addMonthNoOverflow())
            ->when($filter->agencyId !== null, fn (Builder $query) => $query->where('agency_id', $filter->agencyId))
            ->when($filter->categoryId !== null, fn (Builder $query) => $query->where('vehicle_category_id', $filter->categoryId))
            ->when($filter->vehicleId !== null, fn (Builder $query) => $query->where('vehicle_id', $filter->vehicleId))
            ->when($filter->financing !== null, fn (Builder $query) => $query->whereHas('vehicle', fn (Builder $vehicle) => $vehicle->withoutGlobalScopes()->where('financing_mode', $filter->financing)))
            ->get(['id', 'agency_id', 'vehicle_id', 'vehicle_category_id', 'quote'])
            ->all();
    }

    /**
     * Véhicules du filtre (agence de rattachement), dans la portée de l'utilisateur.
     *
     * @return Collection<int, Vehicle>
     */
    private function vehicles(StatisticsFilter $filter): Collection
    {
        return Vehicle::query()
            ->when($filter->agencyId !== null, fn (Builder $query) => $query->where('agency_id', $filter->agencyId))
            ->when($filter->categoryId !== null, fn (Builder $query) => $query->where('vehicle_category_id', $filter->categoryId))
            ->when($filter->vehicleId !== null, fn (Builder $query) => $query->whereKey($filter->vehicleId))
            ->when($filter->financing !== null, fn (Builder $query) => $query->where('financing_mode', $filter->financing))
            ->get();
    }

    /**
     * Jours facturés du devis d'un contrat : saison et prix du jour.
     *
     * @return list<array{season: string|null, amount: Money}>
     */
    private static function quoteDays(Contract $contract): array
    {
        $days = [];
        foreach ((array) ($contract->quote['days'] ?? []) as $day) {
            if (! is_array($day) || ! isset($day['daily_amount'])) {
                continue;
            }
            $days[] = ['season' => isset($day['season']) ? (string) $day['season'] : null, 'amount' => Money::of((string) $day['daily_amount'])];
        }

        return $days;
    }

    /**
     * @param  list<Contract>  $contracts
     * @return array{price: ?Money, duration: ?string}
     */
    private static function priceAndDuration(array $contracts): array
    {
        $days = 0;
        $amount = Money::zero();
        $counted = 0;

        foreach ($contracts as $contract) {
            $quote = self::quoteDays($contract);
            if ($quote === []) {
                continue;
            }
            $counted++;
            $days += count($quote);
            foreach ($quote as $day) {
                $amount = $amount->plus($day['amount']);
            }
        }

        return ['price' => Ratios::amountPer($amount, $days), 'duration' => self::average($days, $counted)];
    }

    /** Moyenne à une décimale, null sans élément. */
    private static function average(int $sum, int $count): ?string
    {
        return $count > 0 ? (string) BigDecimal::of($sum)->dividedBy($count, 1, RoundingMode::HalfUp) : null;
    }

    /**
     * @param  list<KpiMonthlyVehicle>  $lines
     * @return array{revenue: Money, charges: Money, rented_days: int, available_days: int, immobilised_days: int, contracts: int}
     */
    private static function kpiSums(array $lines): array
    {
        $sums = ['revenue' => Money::zero(), 'charges' => Money::zero(), 'rented_days' => 0, 'available_days' => 0, 'immobilised_days' => 0, 'contracts' => 0];

        foreach ($lines as $line) {
            $sums['revenue'] = $sums['revenue']->plus($line->revenue_excl_tax);
            $sums['charges'] = $sums['charges']->plus($line->totalCharges());
            $sums['rented_days'] += $line->rented_days;
            $sums['available_days'] += $line->available_days;
            $sums['immobilised_days'] += $line->immobilised_days;
            $sums['contracts'] += $line->contracts_count;
        }

        return $sums;
    }
}
