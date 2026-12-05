<?php

declare(strict_types=1);

namespace App\Filament\Resources\Incidents;

use App\Enums\IncidentStatus;
use App\Filament\Concerns\FrenchTitles;
use App\Filament\Resources\Incidents\Pages\CreateIncident;
use App\Filament\Resources\Incidents\Pages\ListIncidents;
use App\Filament\Resources\Incidents\Pages\ViewIncident;
use App\Filament\Tables\StatusColumn;
use App\Models\Incident;
use App\Support\Money\Money;
use App\Support\Ui\Format;
use App\Support\Ui\PresentsStatus;
use BackedEnum;
use Filament\Resources\Resource;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;

/**
 * Sinistres (G-06, BO-Sinistre, numéros SN-) : ceux des agences de l'utilisateur (RG-13).
 * Entrée de menu : « Maintenance et sinistres » (BO-Maintenance). Toute écriture passe
 * par App\Domain\Maintenance ; aucune suppression.
 */
class IncidentResource extends Resource
{
    use FrenchTitles;

    protected static ?string $model = Incident::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedExclamationTriangle;

    protected static ?string $modelLabel = 'sinistre';

    protected static ?string $pluralModelLabel = 'sinistres';

    protected static ?string $slug = 'parc/sinistres';

    protected static ?string $recordTitleAttribute = 'number';

    protected static bool $isGloballySearchable = false;

    public static function table(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn ($query) => $query->with(['vehicle', 'agency']))
            ->defaultSort('occurred_at', 'desc')
            ->columns([
                TextColumn::make('number')->label('N°')->searchable(),
                TextColumn::make('vehicle')->label('Véhicule')->state(fn (Incident $record): string => $record->vehicle->label()),
                TextColumn::make('occurred_at')->label('Date')->formatStateUsing(fn ($state): string => Format::dateTime($state))->sortable(),
                TextColumn::make('location')->label('Lieu')->placeholder('—'),
                TextColumn::make('estimated_amount')->label('Estimé')->formatStateUsing(fn (?Money $state): string => Format::money($state))->alignEnd(),
                TextColumn::make('indemnified_amount')->label('Indemnisé')->formatStateUsing(fn (?Money $state): string => Format::money($state))->alignEnd(),
                StatusColumn::make('status', 'Statut', fn (Incident $record): PresentsStatus => $record->status),
                TextColumn::make('agency.name')->label('Agence'),
            ])
            ->filters([
                SelectFilter::make('status')->label('Statut')
                    ->options(collect(IncidentStatus::cases())->mapWithKeys(fn (IncidentStatus $status): array => [$status->value => $status->label()])->all()),
            ])
            ->recordUrl(fn (Incident $record): string => self::getUrl('view', ['record' => $record]))
            ->toolbarActions([]);
    }

    public static function getPages(): array
    {
        return [
            'index' => ListIncidents::route('/'),
            'create' => CreateIncident::route('/nouveau'),
            'view' => ViewIncident::route('/{record}'),
        ];
    }
}
