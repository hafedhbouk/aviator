<?php

declare(strict_types=1);

namespace App\Filament\Resources\Transfers;

use App\Enums\TransferStatus;
use App\Filament\Concerns\FrenchTitles;
use App\Filament\Resources\Transfers\Pages\CreateTransfer;
use App\Filament\Resources\Transfers\Pages\ListTransfers;
use App\Filament\Resources\Transfers\Pages\ViewTransfer;
use App\Filament\Tables\StatusColumn;
use App\Models\Transfer;
use App\Models\User;
use App\Support\Ui\Format;
use App\Support\Ui\PresentsStatus;
use BackedEnum;
use Filament\Resources\Resource;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

/**
 * Suivi des transferts entre agences (avenant « Évolutions du parc », lot E7, numéros TR-) :
 * ceux qui partent de l'une des agences de l'utilisateur ou y arrivent (Transfer::visibleTo).
 * Hors menu normatif : accès par le bouton « Transferts » de la liste des véhicules. Toute
 * écriture passe par App\Domain\Transfers ; aucune suppression.
 */
class TransferResource extends Resource
{
    use FrenchTitles;

    protected static ?string $model = Transfer::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedArrowsRightLeft;

    protected static ?string $modelLabel = 'transfert';

    protected static ?string $pluralModelLabel = 'transferts';

    protected static ?string $slug = 'parc/transferts';

    protected static ?string $recordTitleAttribute = 'number';

    protected static bool $isGloballySearchable = false;

    /**
     * @return Builder<Transfer>
     */
    public static function getEloquentQuery(): Builder
    {
        $user = auth()->user();

        /** @var Builder<Transfer> $query */
        $query = parent::getEloquentQuery();

        return $user instanceof User ? $query->visibleTo($user) : $query->whereKey([]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn ($query) => $query->with(['vehicle', 'fromAgency', 'toAgency']))
            ->defaultSort('created_at', 'desc')
            ->columns([
                TextColumn::make('number')->label('N°')->searchable(),
                TextColumn::make('vehicle')->label('Véhicule')->state(fn (Transfer $record): string => $record->vehicle->label()),
                TextColumn::make('fromAgency.name')->label('De'),
                TextColumn::make('toAgency.name')->label('Vers'),
                TextColumn::make('needed_on')->label('Souhaité le')->formatStateUsing(fn ($state): string => Format::date($state))->sortable(),
                TextColumn::make('departed_at')->label('Parti le')->formatStateUsing(fn ($state): string => Format::dateTime($state))->placeholder('—'),
                TextColumn::make('arrived_at')->label('Reçu le')->formatStateUsing(fn ($state): string => Format::dateTime($state))->placeholder('—'),
                StatusColumn::make('status', 'État', fn (Transfer $record): PresentsStatus => $record->status),
            ])
            ->filters([
                SelectFilter::make('status')->label('État')
                    ->options(collect(TransferStatus::cases())->mapWithKeys(fn (TransferStatus $status): array => [$status->value => $status->label()])->all()),
            ])
            ->recordUrl(fn (Transfer $record): string => self::getUrl('view', ['record' => $record]))
            ->toolbarActions([]);
    }

    public static function getPages(): array
    {
        return [
            'index' => ListTransfers::route('/'),
            'create' => CreateTransfer::route('/nouveau'),
            'view' => ViewTransfer::route('/{record}'),
        ];
    }
}
