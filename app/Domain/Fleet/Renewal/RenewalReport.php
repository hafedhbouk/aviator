<?php

declare(strict_types=1);

namespace App\Domain\Fleet\Renewal;

use App\Enums\RenewalRecommendation;
use App\Models\Vehicle;
use App\Models\VehicleFinancing;
use App\Support\Money\Money;
use Carbon\CarbonImmutable;

/**
 * Situation d'un véhicule pour le renouvellement du parc (lot E8) : âge, kilométrage, marge
 * sur 12 mois, seuils, leasing en cours et recommandation. Produit par FleetRenewal.
 */
final readonly class RenewalReport
{
    /**
     * @param  list<RenewalThreshold>  $thresholds  âge, kilométrage, marge, dans cet ordre
     */
    public function __construct(
        public Vehicle $vehicle,
        public ?int $ageMonths,
        public int $mileage,
        public ?Money $margin12Months,
        public array $thresholds,
        public RenewalRecommendation $recommendation,
        public ?VehicleFinancing $leasing,
        public ?CarbonImmutable $optionOn,
        public ?int $optionDays,
    ) {}

    /** Seuils atteints ou proches. */
    public function counted(): int
    {
        return count(array_filter($this->thresholds, fn (RenewalThreshold $threshold): bool => $threshold->state->counts()));
    }

    /** Seuils évalués (réglage renseigné et valeur connue). */
    public function evaluated(): int
    {
        return count(array_filter($this->thresholds, fn (RenewalThreshold $threshold): bool => $threshold->state !== ThresholdState::Unknown));
    }

    public function threshold(string $kind): ?RenewalThreshold
    {
        foreach ($this->thresholds as $threshold) {
            if ($threshold->kind === $kind) {
                return $threshold;
            }
        }

        return null;
    }

    /** Précision affichée à côté de la recommandation (« 3 seuils sur 3 », « marge », « 40 j »). */
    public function reason(): string
    {
        return match ($this->recommendation) {
            RenewalRecommendation::Dispose => $this->counted().' seuils sur '.$this->evaluated(),
            RenewalRecommendation::Review => self::names(array_values(array_filter($this->thresholds, fn (RenewalThreshold $threshold): bool => $threshold->state->counts()))),
            RenewalRecommendation::OptionDecision => $this->optionDays === null ? '' : ($this->optionDays < 0 ? 'date dépassée' : $this->optionDays.' j'),
            RenewalRecommendation::Keep => '',
        };
    }

    /**
     * Phrase de la fiche de décision (« Recommandation : céder. 3 seuils atteints ou proches,
     * et la marge baisse sur un an. »), `$falling` venant de RenewalDecision::trend().
     */
    public function sentence(bool $falling): string
    {
        $counted = $this->counted();
        $seuils = $counted.' seuil'.($counted > 1 ? 's' : '').' atteint'.($counted > 1 ? 's' : '').' ou proche'.($counted > 1 ? 's' : '');
        $trend = $falling ? ', et la marge des 12 derniers mois est inférieure à celle des 12 mois précédents' : '';

        return match ($this->recommendation) {
            RenewalRecommendation::Dispose => "Recommandation : céder. {$seuils} sur {$this->evaluated()}{$trend}.",
            RenewalRecommendation::Review => "Recommandation : à examiner. {$seuils} ({$this->reason()}){$trend}.",
            RenewalRecommendation::OptionDecision => 'Recommandation : décider de l\'option du leasing avant le '.($this->optionOn?->format('d/m/Y') ?? '—').'.',
            RenewalRecommendation::Keep => 'Recommandation : garder. Aucun seuil atteint ni proche'.$trend.'.',
        };
    }

    /** Âge lisible : « 5 ans 9 mois », « 1 an 2 mois », « 8 mois ». */
    public static function ageLabel(?int $months): string
    {
        if ($months === null) {
            return '—';
        }

        $years = intdiv($months, 12);
        $rest = $months % 12;
        $parts = [];
        if ($years > 0) {
            $parts[] = $years.($years === 1 ? ' an' : ' ans');
        }
        if ($rest > 0 || $years === 0) {
            $parts[] = $rest.' mois';
        }

        return implode(' ', $parts);
    }

    /**
     * Ordre de la liste : recommandation, puis nombre de seuils atteints ou proches
     * (décroissant), puis marge sur 12 mois croissante (marge inconnue en dernier), puis
     * immatriculation.
     */
    public static function compare(self $a, self $b): int
    {
        $order = [$a->recommendation->rank(), -$a->counted()] <=> [$b->recommendation->rank(), -$b->counted()];
        if ($order !== 0) {
            return $order;
        }

        if ($a->margin12Months !== null && $b->margin12Months !== null) {
            $order = $a->margin12Months->compareTo($b->margin12Months);
        } elseif ($a->margin12Months !== null || $b->margin12Months !== null) {
            $order = $a->margin12Months === null ? 1 : -1;
        }

        return $order !== 0 ? $order : strcmp((string) $a->vehicle->plate_number, (string) $b->vehicle->plate_number);
    }

    /**
     * @param  list<RenewalThreshold>  $thresholds
     */
    private static function names(array $thresholds): string
    {
        $names = array_map(fn (RenewalThreshold $threshold): string => $threshold->name(), $thresholds);
        $last = array_pop($names);

        return $names === [] ? (string) $last : implode(', ', $names).' et '.$last;
    }
}
