<?php

namespace App\Filament\Resources\Reservations\Tables;

use App\Domain\Availability\Actions\SaveReservation;
use App\Filament\Tables\StatusColumn;
use App\Filament\Tables\VehicleColumn;
use App\Models\Agency;
use App\Models\Reservation;
use App\Models\Vehicle;
use App\Support\Money\Money;
use App\Support\Ui\Format;
use Filament\Actions\ViewAction;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;

/**
 * Liste des réservations des agences de l'utilisateur (RG-13), BO-Resa-Liste. Nom du client
 * seulement (D13 : aucune coordonnée), aucune suppression, aucun export.
 */
class ReservationsTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn ($query) => $query->with(['customer', 'category', 'vehicle.category', 'agency']))
            ->defaultSort('starts_at')
            ->defaultPaginationPageOption(25)
            ->columns([
                TextColumn::make('number')->label('N°')->searchable()->sortable()
                    ->weight('semibold')->color('primary')->extraAttributes(['class' => 'av-tabular'])
                    // Demande de l'espace client (D114) : à traiter depuis la réservation.
                    ->description(fn (Reservation $record): ?string => $record->channel === SaveReservation::CHANNEL_ONLINE ? 'En ligne' : null),
                TextColumn::make('customer_name')->label('Client')
                    ->state(fn (Reservation $record): string => $record->customer->displayName()),
                VehicleColumn::make('vehicle_or_category', 'Véhicule ou catégorie', fn (Reservation $record): Vehicle|string => $record->vehicle
                    ?? ($record->category->name ?? '—').' · véhicule à affecter')->visibleFrom('md'),
                TextColumn::make('starts_at')->label('Période')->sortable()
                    ->formatStateUsing(fn (Reservation $record): string => Format::dateTime($record->starts_at))
                    ->description(fn (Reservation $record): string => '→ '.Format::dateTime($record->ends_at))
                    ->extraAttributes(['class' => 'av-tabular']),
                TextColumn::make('agency.name')->label('Agence')->visibleFrom('xl'),
                TextColumn::make('estimated_total_amount')->label('Estimation HT')->alignEnd()->visibleFrom('xl')
                    ->formatStateUsing(fn (?Money $state): string => Format::money($state))
                    ->extraAttributes(['class' => 'av-tabular']),
                StatusColumn::make('status'),
            ])
            ->filters([
                SelectFilter::make('agency_id')->label('Agence')
                    ->options(fn (): array => Agency::query()->orderBy('name')->pluck('name', 'id')->all()),
                SelectFilter::make('channel')->label('Canal')
                    ->options(['counter' => 'Comptoir', SaveReservation::CHANNEL_ONLINE => 'En ligne']),
            ])
            ->recordActions([
                ViewAction::make()->iconButton(),
            ])
            ->toolbarActions([]);
    }
}
