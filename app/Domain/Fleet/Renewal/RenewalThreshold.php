<?php

declare(strict_types=1);

namespace App\Domain\Fleet\Renewal;

/**
 * Un seuil de renouvellement d'un véhicule (âge, kilométrage, marge sur 12 mois) : position et
 * phrase de la fiche de décision (« seuil de 5 ans dépassé », « seuil de 100 000 km dans
 * 1 880 km »…).
 */
final readonly class RenewalThreshold
{
    /**
     * @param  'age'|'mileage'|'margin'  $kind
     */
    public function __construct(
        public string $kind,
        public ThresholdState $state,
        public string $sentence,
    ) {}

    /** Nom court, pour la raison de la recommandation (« marge », « âge et kilométrage »). */
    public function name(): string
    {
        return match ($this->kind) {
            'age' => 'âge',
            'mileage' => 'kilométrage',
            'margin' => 'marge',
        };
    }
}
