<?php

declare(strict_types=1);

namespace App\Filament\Resources\Transfers\Pages;

use App\Filament\Resources\Transfers\TransferResource;
use App\Filament\Resources\Vehicles\VehicleResource;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;

/**
 * Suivi des transferts (lot E7) : demandés, accordés, en route, reçus.
 */
class ListTransfers extends ListRecords
{
    protected static string $resource = TransferResource::class;

    public function getTitle(): string
    {
        return 'Transferts entre agences';
    }

    /**
     * @return array<string, string>
     */
    public function getBreadcrumbs(): array
    {
        return [VehicleResource::getUrl() => 'Parc', 'Transferts'];
    }

    protected function getHeaderActions(): array
    {
        return [
            CreateAction::make()->label('+ Demander un transfert'),
        ];
    }
}
