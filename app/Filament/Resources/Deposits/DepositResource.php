<?php

namespace App\Filament\Resources\Deposits;

use App\Filament\Concerns\FrenchTitles;
use App\Filament\Resources\Contracts\ContractResource;
use App\Filament\Resources\Deposits\Pages\ListDeposits;
use App\Filament\Resources\Deposits\Pages\ViewDeposit;
use App\Filament\Tables\StatusColumn;
use App\Models\Agency;
use App\Models\Deposit;
use App\Support\Money\Money;
use App\Support\Ui\PresentsStatus;
use App\Support\Ui\StatusPresenter;
use BackedEnum;
use Carbon\CarbonImmutable;
use Filament\Actions\Action;
use Filament\Resources\Resource;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\Filter;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use UnitEnum;

/**
 * Cautions des agences de l'utilisateur (module F, RG-13) : en cours par défaut, avec
 * leur ancienneté (F-08), hors chiffre d'affaires (F-07). Réception, restitution et
 * retenue se font depuis la fiche du contrat ; aucune modification ni suppression.
 */
class DepositResource extends Resource
{
    use FrenchTitles;

    protected static ?string $model = Deposit::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedShieldCheck;

    protected static string|UnitEnum|null $navigationGroup = 'Facturation';

    protected static ?int $navigationSort = 4;

    protected static ?string $modelLabel = 'caution';

    protected static ?string $pluralModelLabel = 'cautions';

    protected static ?string $navigationLabel = 'Cautions';

    protected static ?string $slug = 'facturation/cautions';

    protected static bool $isGloballySearchable = false;

    public static function canCreate(): bool
    {
        return false;
    }

    public static function table(Table $table): Table
    {
        $money = fn (?Money $state): string => $state?->format() ?? '—';

        return $table
            ->modifyQueryUsing(fn ($query) => $query->with(['contract', 'agency']))
            ->defaultSort('received_at')
            ->columns([
                TextColumn::make('receipt_number')->label('Reçu')->searchable(),
                TextColumn::make('contract.number')->label('Contrat')
                    ->url(fn (Deposit $record): string => ContractResource::getUrl('view', ['record' => $record->contract_id])),
                TextColumn::make('received_at')->label('Reçue le')->formatStateUsing(fn ($state): string => $state?->timezone((string) config('app.timezone'))->format('d/m/Y') ?? '—')->sortable(),
                TextColumn::make('age')->label('Ancienneté')
                    ->state(fn (Deposit $record): string => (int) $record->received_at->timezone((string) config('app.timezone'))->startOfDay()
                        ->diffInDays(CarbonImmutable::now()->timezone((string) config('app.timezone'))->startOfDay()).' j'),
                TextColumn::make('amount_received')->label('Reçue')->formatStateUsing($money),
                TextColumn::make('refunded_amount')->label('Restituée')->formatStateUsing($money),
                TextColumn::make('retained_amount')->label('Retenue')->formatStateUsing($money),
                TextColumn::make('remaining')->label('Reste')->state(fn (Deposit $record): string => $record->remaining()->format()),
                StatusColumn::make('status', 'État', fn (Deposit $record): PresentsStatus => StatusPresenter::deposit($record)),
                TextColumn::make('agency.name')->label('Agence'),
            ])
            ->filters([
                Filter::make('open')->label('En cours (reste à rendre ou retenir)')->default()
                    // Reste = reçu − restitué − retenu, calculé par le modèle (aucun SQL brut).
                    ->query(fn (Builder $query): Builder => $query->whereKey(
                        Deposit::query()->get()->filter(fn (Deposit $deposit): bool => $deposit->remaining()->isPositive())->modelKeys(),
                    )),
                SelectFilter::make('agency_id')->label('Agence')
                    ->options(fn (): array => Agency::query()->orderBy('name')->pluck('name', 'id')->all()),
            ])
            ->recordActions([
                Action::make('receipt')->label('Reçu')->icon(Heroicon::OutlinedDocumentArrowDown)->color('gray')
                    ->url(fn (Deposit $record): string => route('filament.admin.documents.deposit', ['deposit' => $record->id])),
                Action::make('contract')->label('Contrat')->icon(Heroicon::OutlinedDocumentText)->color('gray')
                    ->url(fn (Deposit $record): string => ContractResource::getUrl('view', ['record' => $record->contract_id])),
            ])
            ->toolbarActions([]);
    }

    public static function getPages(): array
    {
        return [
            'index' => ListDeposits::route('/'),
            'view' => ViewDeposit::route('/{record}'),
        ];
    }
}
