<?php

declare(strict_types=1);

namespace App\Filament\Resources\MaintenanceOrders;

use App\Enums\MaintenanceOrderStatus;
use App\Enums\MaintenanceType;
use App\Filament\Concerns\FrenchTitles;
use App\Filament\Resources\MaintenanceOrders\Pages\CreateMaintenanceOrder;
use App\Filament\Resources\MaintenanceOrders\Pages\ListMaintenanceOrders;
use App\Filament\Resources\MaintenanceOrders\Pages\ViewMaintenanceOrder;
use App\Filament\Tables\StatusColumn;
use App\Models\MaintenanceOrder;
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
 * Ordres de maintenance (module G, BO-Maintenance, BO-Intervention) : interventions des
 * agences de l'utilisateur (RG-13). Toute écriture passe par App\Domain\Maintenance ;
 * aucune modification par formulaire générique, aucune suppression.
 */
class MaintenanceOrderResource extends Resource
{
    use FrenchTitles;

    protected static ?string $model = MaintenanceOrder::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedWrenchScrewdriver;

    protected static ?string $modelLabel = 'intervention';

    protected static ?string $pluralModelLabel = 'interventions';

    protected static ?string $navigationLabel = 'Maintenance et sinistres';

    protected static ?string $slug = 'parc/maintenance';

    protected static ?string $recordTitleAttribute = 'number';

    protected static bool $isGloballySearchable = false;

    public static function table(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn ($query) => $query->with(['vehicle', 'supplier', 'agency']))
            ->defaultSort('planned_start_at', 'desc')
            ->columns([
                TextColumn::make('number')->label('N°')->searchable(),
                TextColumn::make('vehicle')->label('Véhicule')->state(fn (MaintenanceOrder $record): string => $record->vehicle->label()),
                TextColumn::make('type')->label('Objet')->formatStateUsing(fn (MaintenanceType $state): string => $state->label()),
                TextColumn::make('supplier.name')->label('Fournisseur')->placeholder('—'),
                TextColumn::make('planned_start_at')->label('Début')->formatStateUsing(fn ($state): string => Format::dateTime($state))->sortable(),
                TextColumn::make('planned_end_at')->label('Fin prévue')->formatStateUsing(fn ($state): string => Format::dateTime($state)),
                TextColumn::make('amount')->label('Montant HT')->formatStateUsing(fn (?Money $state): string => Format::money($state))->alignEnd(),
                StatusColumn::make('status', 'Statut', fn (MaintenanceOrder $record): PresentsStatus => $record->status),
                TextColumn::make('agency.name')->label('Agence'),
            ])
            ->filters([
                SelectFilter::make('status')->label('Statut')
                    ->options(collect(MaintenanceOrderStatus::cases())->mapWithKeys(fn (MaintenanceOrderStatus $status): array => [$status->value => $status->label()])->all()),
                SelectFilter::make('type')->label('Type')
                    ->options(collect(MaintenanceType::cases())->mapWithKeys(fn (MaintenanceType $type): array => [$type->value => $type->label()])->all()),
            ])
            ->recordUrl(fn (MaintenanceOrder $record): string => self::getUrl('view', ['record' => $record]))
            ->toolbarActions([]);
    }

    public static function getPages(): array
    {
        return [
            'index' => ListMaintenanceOrders::route('/'),
            'create' => CreateMaintenanceOrder::route('/nouvelle'),
            'view' => ViewMaintenanceOrder::route('/{record}'),
        ];
    }
}
