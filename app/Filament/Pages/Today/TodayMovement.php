<?php

declare(strict_types=1);

namespace App\Filament\Pages\Today;

use App\Models\Vehicle;
use App\Support\Ui\StatusDisplay;
use Carbon\CarbonImmutable;

/**
 * Une ligne de départ ou de retour de « Aujourd'hui » (heure, véhicule, client, statut,
 * action de la ligne), prête à afficher.
 */
final readonly class TodayMovement
{
    public const DEPARTURE = 'departure';

    public const RETURN = 'return';

    /**
     * @param  list<StatusDisplay>  $notes
     */
    public function __construct(
        public string $kind,
        public CarbonImmutable $at,
        public string $time,
        public string $number,
        public string $customer,
        public ?Vehicle $vehicle,
        public string $vehicleLabel,
        public StatusDisplay $status,
        public array $notes,
        public string $actionLabel,
        public string $actionUrl,
        public bool $primary,
        public string $url,
        public bool $late = false,
        public bool $done = false,
    ) {}
}
