<?php

declare(strict_types=1);

namespace App\Domain\Fleet\Renewal;

/**
 * Position d'un véhicule par rapport à un seuil de renouvellement (lot E8, Q137, Q142).
 */
enum ThresholdState: string
{
    /** Seuil atteint ou dépassé. */
    case Reached = 'reached';

    /** À moins de `stats.renewal_near_percent` du seuil (âge, kilométrage). */
    case Near = 'near';

    /** En deçà du seuil. */
    case Clear = 'clear';

    /** Seuil vide dans les réglages, ou valeur du véhicule inconnue : non évalué. */
    case Unknown = 'unknown';

    public function counts(): bool
    {
        return $this === self::Reached || $this === self::Near;
    }
}
