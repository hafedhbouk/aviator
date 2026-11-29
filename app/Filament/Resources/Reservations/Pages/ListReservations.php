<?php

namespace App\Filament\Resources\Reservations\Pages;

use App\Enums\ReservationStatus;
use App\Filament\Pages\Planning;
use App\Filament\Resources\Reservations\ReservationResource;
use App\Filament\Tables\StatusTabs;
use Filament\Actions\Action;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;
use Filament\Schemas\Components\Tabs\Tab;

class ListReservations extends ListRecords
{
    protected static string $resource = ReservationResource::class;

    protected function getHeaderActions(): array
    {
        return [
            Action::make('planning')->label('Voir le planning')->color('gray')
                ->url(fn (): string => Planning::getUrl())
                ->visible(fn (): bool => Planning::canAccess()),
            CreateAction::make()->label('+ Nouvelle réservation'),
        ];
    }

    /**
     * Pastilles de BO-Resa-Liste (Toutes · Brouillon · Confirmée · Convertie en contrat ·
     * Expirée · Annulée), puis les statuts existants absents de la maquette (C4).
     *
     * @return array<string, Tab>
     */
    public function getTabs(): array
    {
        return StatusTabs::make(ReservationResource::getEloquentQuery(), 'status', [
            ReservationStatus::Draft, ReservationStatus::Confirmed, ReservationStatus::Converted,
            ReservationStatus::Expired, ReservationStatus::Cancelled,
            ReservationStatus::Pending, ReservationStatus::NoShow,
        ], 'Toutes');
    }
}
