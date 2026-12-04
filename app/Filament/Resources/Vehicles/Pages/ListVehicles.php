<?php

namespace App\Filament\Resources\Vehicles\Pages;

use App\Enums\VehicleStatus;
use App\Filament\Resources\Vehicles\VehicleResource;
use App\Filament\Tables\StatusTabs;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;
use Filament\Schemas\Components\Tabs\Tab;

class ListVehicles extends ListRecords
{
    protected static string $resource = VehicleResource::class;

    protected function getHeaderActions(): array
    {
        return [
            CreateAction::make()->label('+ Ajouter un véhicule'),
        ];
    }

    /**
     * Pastilles de statut avec compteurs (BO-Parc-Liste).
     *
     * @return array<string, Tab>
     */
    public function getTabs(): array
    {
        return StatusTabs::make(VehicleResource::getEloquentQuery(), 'status', VehicleStatus::cases());
    }
}
