<?php

namespace App\Filament\Resources\VehicleCategories\Pages;

use App\Filament\Resources\VehicleCategories\VehicleCategoryResource;
use Filament\Actions\EditAction;
use Filament\Resources\Pages\ViewRecord;

class ViewVehicleCategory extends ViewRecord
{
    protected static string $resource = VehicleCategoryResource::class;

    /**
     * Climatisation : oui, non ou non renseignée ; la liste de choix porte « 1 » et « 0 ».
     *
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    protected function mutateFormDataBeforeFill(array $data): array
    {
        return VehicleCategoryResource::fillFeatures($data);
    }

    protected function getHeaderActions(): array
    {
        return [
            EditAction::make(),
        ];
    }
}
