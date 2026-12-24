<?php

declare(strict_types=1);

namespace App\Filament\Resources\Fines;

use App\Enums\FineMatchState;
use App\Enums\FineStatus;
use App\Filament\Concerns\FrenchTitles;
use App\Filament\Resources\Fines\Pages\CreateFine;
use App\Filament\Resources\Fines\Pages\ListFines;
use App\Filament\Resources\Fines\Pages\ViewFine;
use App\Filament\Tables\StatusColumn;
use App\Models\Agency;
use App\Models\Fine;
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
 * Registre des amendes (avenant « Évolutions du parc », lot E6, numéros AM-) : celles des
 * agences de l'utilisateur (RG-13). Hors menu normatif : accès par le bouton « Amendes » de
 * la liste des véhicules. Toute écriture passe par App\Domain\Fines ; aucune suppression.
 */
class FineResource extends Resource
{
    use FrenchTitles;

    protected static ?string $model = Fine::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedDocumentText;

    protected static ?string $modelLabel = 'amende';

    protected static ?string $pluralModelLabel = 'amendes';

    protected static ?string $slug = 'parc/amendes';

    protected static ?string $recordTitleAttribute = 'number';

    protected static bool $isGloballySearchable = false;

    public static function table(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn ($query) => $query->with(['vehicle', 'agency', 'contract']))
            ->defaultSort('offence_at', 'desc')
            ->columns([
                TextColumn::make('number')->label('N°')->searchable(),
                TextColumn::make('plate_number')->label('Véhicule')->searchable()
                    ->state(fn (Fine $record): string => $record->vehicle->label()),
                TextColumn::make('offence_at')->label('Infraction')->sortable()
                    ->state(fn (Fine $record): string => Format::dateTime($record->offence_at).' · '.$record->nature),
                TextColumn::make('contract.number')->label('Contrat')->placeholder('Hors location'),
                StatusColumn::make('match_state', 'Recherche', fn (Fine $record): PresentsStatus => $record->match_state),
                TextColumn::make('amount')->label('Montant')->formatStateUsing(fn (Money $state): string => Format::money($state))->alignEnd(),
                TextColumn::make('due_on')->label('Échéance')->formatStateUsing(fn ($state): string => Format::date($state))->sortable(),
                StatusColumn::make('status', 'État', fn (Fine $record): PresentsStatus => $record->status),
                TextColumn::make('agency.name')->label('Agence'),
            ])
            ->filters([
                SelectFilter::make('status')->label('État')
                    ->options(collect(FineStatus::cases())->mapWithKeys(fn (FineStatus $status): array => [$status->value => $status->label()])->all()),
                SelectFilter::make('match_state')->label('Recherche')
                    ->options(collect(FineMatchState::cases())->mapWithKeys(fn (FineMatchState $state): array => [$state->value => $state->label()])->all()),
                SelectFilter::make('agency_id')->label('Agence')
                    ->options(fn (): array => Agency::query()->whereIn('id', auth()->user()?->authorizedAgencyIds() ?? [])->orderBy('name')->pluck('name', 'id')->all()),
            ])
            ->recordUrl(fn (Fine $record): string => self::getUrl('view', ['record' => $record]))
            ->toolbarActions([]);
    }

    public static function getPages(): array
    {
        return [
            'index' => ListFines::route('/'),
            'create' => CreateFine::route('/nouvelle'),
            'view' => ViewFine::route('/{record}'),
        ];
    }
}
