<?php

declare(strict_types=1);

namespace App\Domain\Maintenance;

use App\Models\MaintenanceOrder;
use App\Models\VehicleBlock;

/**
 * Résultat d'une planification ou d'une replanification : l'intervention et les
 * occupations qu'elle chevauche (réservations à réaffecter, D69).
 */
final readonly class PlannedOrder
{
    /**
     * @param  list<VehicleBlock>  $overlapping
     */
    public function __construct(
        public MaintenanceOrder $order,
        public array $overlapping,
    ) {}
}
