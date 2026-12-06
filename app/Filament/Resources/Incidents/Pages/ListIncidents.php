<?php

declare(strict_types=1);

namespace App\Filament\Resources\Incidents\Pages;

use App\Filament\Resources\Incidents\IncidentResource;
use App\Filament\Resources\MaintenanceOrders\MaintenanceOrderResource;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;

/**
 * Liste des sinistres ; ils rejoignent le tableau « Interventions et sinistres » de la
 * page « Maintenance et sinistres » au lot L5.
 */
class ListIncidents extends ListRecords
{
    protected static string $resource = IncidentResource::class;

    public function getTitle(): string
    {
        return 'Sinistres';
    }

    /**
     * @return array<string, string>
     */
    public function getBreadcrumbs(): array
    {
        return [MaintenanceOrderResource::getUrl() => 'Maintenance et sinistres', 'Sinistres'];
    }

    protected function getHeaderActions(): array
    {
        return [
            CreateAction::make()->label('Déclarer un sinistre'),
        ];
    }
}
