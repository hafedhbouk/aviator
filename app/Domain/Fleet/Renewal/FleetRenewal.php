<?php

declare(strict_types=1);

namespace App\Domain\Fleet\Renewal;

use App\Domain\Statistics\Profitability;
use App\Domain\Statistics\StatisticsFilter;
use App\Enums\FinancingMode;
use App\Enums\FinancingType;
use App\Enums\RenewalRecommendation;
use App\Enums\VehicleStatus;
use App\Models\Vehicle;
use App\Models\VehicleFinancing;
use App\Settings\FleetSettings;
use App\Settings\StatisticsSettings;
use App\Support\Money\Money;
use App\Support\Ui\Format;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Carbon\CarbonImmutable;

/**
 * Renouvellement du parc (avenant « Évolutions du parc », lot E8, D145, Q137, Q142) : pour
 * chaque véhicule au parc, âge, kilométrage et marge sur 12 mois comparés aux seuils de la
 * direction, leasing à échéance proche, et recommandation (affichée seulement : la décision
 * reste celle de la direction).
 *
 * Règles (plan `docs/plans/evolutions_parc.md` §6) :
 * - seuils : `stats.renewal_age_months`, `stats.renewal_mileage` (communs avec l'indicateur
 *   I-16), `stats.renewal_margin_12_months` ; « proche » à moins de
 *   `stats.renewal_near_percent` % du seuil d'âge ou de kilométrage ; seuil vide : non évalué ;
 * - marge sur 12 mois : celle des statistiques et de la carte « Rentabilité » de la fiche (E1) ;
 * - « Option à décider » : leasing sans issue dont la date d'option (sinon la fin) tombe dans
 *   `fleet.health_financing_watch_days`, ou est passée ;
 * - « Céder » : au moins 2 seuils atteints ou proches dont un atteint, véhicule acheté
 *   seulement ; « À examiner » : au moins un seuil atteint ou proche ; sinon « Garder ».
 */
final class FleetRenewal
{
    public function __construct(private readonly Profitability $profitability) {}

    /**
     * Véhicules au parc (portée d'agence du modèle), les plus urgents en tête.
     *
     * @return list<RenewalReport>
     */
    public function fleet(?int $agencyId = null, ?CarbonImmutable $today = null): array
    {
        $today = self::day($today);
        $vehicles = Vehicle::query()
            ->where('status', '<>', VehicleStatus::Retired->value)
            ->when($agencyId !== null, fn ($query) => $query->where('current_agency_id', $agencyId))
            ->with(['currentAgency', 'category'])
            ->orderBy('plate_number')
            ->get();

        $margins = $this->margins($today);
        $leasings = $this->openLeasings($vehicles->modelKeys());

        $reports = $vehicles->map(fn (Vehicle $vehicle): RenewalReport => $this->build(
            $vehicle,
            $margins[$vehicle->id] ?? null,
            $leasings[$vehicle->id] ?? null,
            $today,
        ))->all();

        usort($reports, RenewalReport::compare(...));

        return $reports;
    }

    public function for(Vehicle $vehicle, ?CarbonImmutable $today = null): RenewalReport
    {
        $today = self::day($today);
        $filter = StatisticsFilter::twelveMonths($today, vehicleId: $vehicle->id);
        $row = $this->profitability->ranking($filter)[0] ?? null;

        return $this->build($vehicle, $row?->margin12Months, $this->openLeasings([$vehicle->id])[$vehicle->id] ?? null, $today);
    }

    /**
     * Leasing en cours (sans issue enregistrée) d'un véhicule, le plus récent.
     */
    public static function openLeasing(Vehicle $vehicle): ?VehicleFinancing
    {
        return VehicleFinancing::query()
            ->where('vehicle_id', $vehicle->id)
            ->where('type', FinancingType::Leasing->value)
            ->whereNull('outcome')
            ->orderByDesc('first_due_on')
            ->first();
    }

    /** Date à laquelle la direction doit avoir décidé : date d'option, sinon fin du leasing. */
    public static function optionDate(VehicleFinancing $leasing): CarbonImmutable
    {
        return $leasing->purchase_option_on ?? $leasing->ends_on;
    }

    private function build(Vehicle $vehicle, ?Money $margin, ?VehicleFinancing $leasing, CarbonImmutable $today): RenewalReport
    {
        $settings = app(StatisticsSettings::class);
        $near = max(0, $settings->renewal_near_percent);
        $age = $vehicle->acquired_on !== null ? (int) $vehicle->acquired_on->diffInMonths($today) : null;
        $mileage = (int) $vehicle->mileage;

        $thresholds = [
            self::ageThreshold($age, $settings->renewal_age_months, $near),
            self::mileageThreshold($mileage, $settings->renewal_mileage, $near),
            self::marginThreshold($margin, $settings->renewal_margin_12_months),
        ];

        $optionOn = $leasing !== null ? self::optionDate($leasing) : null;
        $optionDays = $optionOn !== null ? (int) $today->diffInDays($optionOn, false) : null;

        return new RenewalReport(
            vehicle: $vehicle,
            ageMonths: $age,
            mileage: $mileage,
            margin12Months: $margin,
            thresholds: $thresholds,
            recommendation: self::recommend($vehicle, $thresholds, $optionDays),
            leasing: $leasing,
            optionOn: $optionOn,
            optionDays: $optionDays,
        );
    }

    /**
     * @param  list<RenewalThreshold>  $thresholds
     */
    private static function recommend(Vehicle $vehicle, array $thresholds, ?int $optionDays): RenewalRecommendation
    {
        if ($optionDays !== null && $optionDays <= app(FleetSettings::class)->health_financing_watch_days) {
            return RenewalRecommendation::OptionDecision;
        }

        $reached = count(array_filter($thresholds, fn (RenewalThreshold $threshold): bool => $threshold->state === ThresholdState::Reached));
        $counted = count(array_filter($thresholds, fn (RenewalThreshold $threshold): bool => $threshold->state->counts()));
        $owned = $vehicle->financing_mode !== FinancingMode::Leasing;

        return match (true) {
            $owned && $counted >= 2 && $reached >= 1 => RenewalRecommendation::Dispose,
            $counted >= 1 => RenewalRecommendation::Review,
            default => RenewalRecommendation::Keep,
        };
    }

    private static function ageThreshold(?int $age, ?int $limit, int $nearPercent): RenewalThreshold
    {
        if ($limit === null || $limit < 1 || $age === null) {
            return new RenewalThreshold('age', ThresholdState::Unknown, $limit === null ? 'seuil d\'âge non réglé' : 'date d\'achat inconnue');
        }

        $label = RenewalReport::ageLabel($limit);
        if ($age >= $limit) {
            return new RenewalThreshold('age', ThresholdState::Reached, "seuil de {$label} dépassé");
        }

        $left = $limit - $age;
        $state = $left <= self::nearMargin($limit, $nearPercent) ? ThresholdState::Near : ThresholdState::Clear;

        return new RenewalThreshold('age', $state, "seuil de {$label} dans ".RenewalReport::ageLabel($left));
    }

    private static function mileageThreshold(int $mileage, ?int $limit, int $nearPercent): RenewalThreshold
    {
        if ($limit === null || $limit < 1) {
            return new RenewalThreshold('mileage', ThresholdState::Unknown, 'seuil de kilométrage non réglé');
        }

        $label = Format::km($limit);
        if ($mileage >= $limit) {
            return new RenewalThreshold('mileage', ThresholdState::Reached, "seuil de {$label} dépassé");
        }

        $left = $limit - $mileage;
        $state = $left <= self::nearMargin($limit, $nearPercent) ? ThresholdState::Near : ThresholdState::Clear;

        return new RenewalThreshold('mileage', $state, "seuil de {$label} dans ".Format::km($left));
    }

    private static function marginThreshold(?Money $margin, ?string $limit): RenewalThreshold
    {
        if ($limit === null || $limit === '') {
            return new RenewalThreshold('margin', ThresholdState::Unknown, 'seuil de marge non réglé');
        }
        if ($margin === null) {
            return new RenewalThreshold('margin', ThresholdState::Unknown, 'aucun chiffre sur 12 mois');
        }

        $threshold = Money::of($limit);
        $label = Format::money($threshold);

        return $margin->isLessThan($threshold)
            ? new RenewalThreshold('margin', ThresholdState::Reached, "sous le seuil de {$label}")
            : new RenewalThreshold('margin', ThresholdState::Clear, "au-dessus du seuil de {$label}");
    }

    /** Écart sous lequel un véhicule est « proche » du seuil (arrondi au supérieur). */
    private static function nearMargin(int $limit, int $percent): int
    {
        return BigDecimal::of($limit)->multipliedBy($percent)->dividedBy(100, 0, RoundingMode::Up)->toInt();
    }

    /**
     * Marge sur 12 mois par véhicule, lue dans l'agrégat comme les statistiques.
     *
     * @return array<int, Money>
     */
    private function margins(CarbonImmutable $today): array
    {
        $margins = [];
        foreach ($this->profitability->ranking(StatisticsFilter::twelveMonths($today)) as $row) {
            $margins[$row->vehicle->id] = $row->margin12Months;
        }

        return $margins;
    }

    /**
     * @param  list<int>  $vehicleIds
     * @return array<int, VehicleFinancing>
     */
    private function openLeasings(array $vehicleIds): array
    {
        $leasings = [];
        VehicleFinancing::query()
            ->whereIn('vehicle_id', $vehicleIds)
            ->where('type', FinancingType::Leasing->value)
            ->whereNull('outcome')
            ->orderBy('first_due_on')
            ->get()
            ->each(function (VehicleFinancing $financing) use (&$leasings): void {
                $leasings[$financing->vehicle_id] = $financing;
            });

        return $leasings;
    }

    private static function day(?CarbonImmutable $today): CarbonImmutable
    {
        return ($today ?? CarbonImmutable::today((string) config('app.timezone')))->startOfDay();
    }
}
