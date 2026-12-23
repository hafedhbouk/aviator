<?php

namespace App\Filament\Resources\Vehicles\Pages;

use App\Enums\VehicleStatus;
use App\Filament\Pages\FleetHealthPage;
use App\Filament\Pages\FleetRenewalPage;
use App\Filament\Resources\Fines\FineResource;
use App\Filament\Resources\Transfers\TransferResource;
use App\Filament\Resources\Vehicles\VehicleResource;
use App\Filament\Tables\StatusTabs;
use Filament\Actions\Action;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;
use Filament\Schemas\Components\Tabs\Tab;
use Filament\Support\Icons\Heroicon;

class ListVehicles extends ListRecords
{
    protected static string $resource = VehicleResource::class;

    protected function getHeaderActions(): array
    {
        return [
            // Avenant « Évolutions du parc », lot E3 : liste « Santé du parc », hors menu normatif.
            Action::make('fleetHealth')->label('Santé du parc')->icon(Heroicon::OutlinedHeart)->color('gray')
                ->url(fn (): string => FleetHealthPage::getUrl())
                ->visible(fn (): bool => FleetHealthPage::canAccess()),
            // Lot E8 : « Renouvellement du parc », hors menu, profils qui voient la rentabilité.
            Action::make('fleetRenewal')->label('Renouvellement du parc')->icon(Heroicon::OutlinedArrowPath)->color('gray')
                ->url(fn (): string => FleetRenewalPage::getUrl())
                ->visible(fn (): bool => FleetRenewalPage::canAccess()),
            // Lot E6 : registre des amendes, hors menu normatif.
            Action::make('fines')->label('Amendes')->icon(Heroicon::OutlinedDocumentText)->color('gray')
                ->url(fn (): string => FineResource::getUrl())
                ->visible(fn (): bool => FineResource::canViewAny()),
            // Lot E7 : suivi des transferts entre agences, hors menu normatif.
            Action::make('transfers')->label('Transferts')->icon(Heroicon::OutlinedArrowsRightLeft)->color('gray')
                ->url(fn (): string => TransferResource::getUrl())
                ->visible(fn (): bool => TransferResource::canViewAny()),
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
