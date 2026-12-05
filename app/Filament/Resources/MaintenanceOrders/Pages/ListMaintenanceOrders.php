<?php

declare(strict_types=1);

namespace App\Filament\Resources\MaintenanceOrders\Pages;

use App\Filament\Resources\Incidents\IncidentResource;
use App\Filament\Resources\MaintenanceOrders\MaintenanceOrderResource;
use App\Models\Incident;
use Filament\Actions\Action;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;

/**
 * Liste des interventions ; la page « Maintenance et sinistres » complète (tuiles,
 * immobilisations, entretiens planifiés, sinistres) arrive au lot L5.
 */
class ListMaintenanceOrders extends ListRecords
{
    protected static string $resource = MaintenanceOrderResource::class;

    public function getTitle(): string
    {
        return 'Maintenance et sinistres';
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('incident')->label('Déclarer un sinistre')->color('gray')
                ->visible(fn (): bool => auth()->user()?->can('create', Incident::class) ?? false)
                ->url(IncidentResource::getUrl('create')),
            CreateAction::make()->label('+ Nouvelle intervention'),
        ];
    }
}
