<?php

declare(strict_types=1);

namespace App\Domain\Maintenance;

use App\Enums\UnavailabilityReason;
use App\Enums\VehicleStatus;
use Carbon\CarbonImmutable;

/**
 * Une période d'immobilisation d'un véhicule (G-07) : statut, motif, début, fin (null :
 * en cours) et jours comptés sur la fenêtre demandée (Immobilisations), en décimal
 * (chaîne, jamais de float).
 */
final readonly class ImmobilisationPeriod
{
    public function __construct(
        public int $vehicleId,
        public VehicleStatus $status,
        public UnavailabilityReason $reason,
        public ?string $detail,
        public CarbonImmutable $startsAt,
        public ?CarbonImmutable $endsAt,
        public string $days,
    ) {}
}
