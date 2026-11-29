<?php

namespace App\Filament\Resources\CashSessions;

use App\Domain\Billing\Cash\CashRegister;
use App\Filament\Billing\BillingScreens;
use App\Filament\Concerns\FrenchTitles;
use App\Filament\Forms\AmountField;
use App\Filament\Resources\CashSessions\Pages\ListCashSessions;
use App\Models\Agency;
use App\Models\CashSession;
use App\Models\User;
use App\Support\Money\Money;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Forms\Components\Textarea;
use Filament\Resources\Resource;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use UnitEnum;

/**
 * Journal de caisse (E-09, Q55) : caisses des agences de l'utilisateur (RG-13), montant
 * attendu, compté, écart et son motif, visibles de l'admin. Ouverture et clôture par un
 * profil de l'agence ; aucune modification ni suppression.
 */
class CashSessionResource extends Resource
{
    use FrenchTitles;

    protected static ?string $model = CashSession::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedCalculator;

    protected static string|UnitEnum|null $navigationGroup = 'Facturation';

    protected static ?int $navigationSort = 3;

    protected static ?string $modelLabel = 'caisse';

    protected static ?string $pluralModelLabel = 'caisses';

    protected static ?string $navigationLabel = 'Journal de caisse';

    protected static ?string $slug = 'facturation/caisses';

    protected static bool $isGloballySearchable = false;

    public static function canCreate(): bool
    {
        return false;
    }

    public static function table(Table $table): Table
    {
        $at = fn ($state): string => $state?->timezone((string) config('app.timezone'))->format('d/m/Y H:i') ?? '—';
        $money = fn (?Money $state): string => $state?->format() ?? '—';

        return $table
            ->modifyQueryUsing(fn ($query) => $query->with('agency'))
            ->defaultSort('business_date', 'desc')
            ->columns([
                TextColumn::make('business_date')->label('Jour')->formatStateUsing(fn ($state): string => $state?->format('d/m/Y') ?? '—')->sortable(),
                TextColumn::make('agency.name')->label('Agence'),
                TextColumn::make('opening_amount')->label('Fond de caisse')->formatStateUsing($money),
                TextColumn::make('expected')->label('Attendu')
                    ->state(fn (CashSession $record): string => ($record->expected_amount ?? CashRegister::expected($record))->format()),
                TextColumn::make('counted_amount')->label('Compté')->formatStateUsing($money)->placeholder('—'),
                TextColumn::make('difference_amount')->label('Écart')->formatStateUsing($money)->placeholder('—')
                    ->color(fn (CashSession $record): ?string => $record->difference_amount !== null && ! $record->difference_amount->isZero() ? 'danger' : null),
                TextColumn::make('difference_reason')->label('Motif de l\'écart')->placeholder('—')->wrap(),
                TextColumn::make('closed_at')->label('Clôturée le')->formatStateUsing($at)->placeholder('Ouverte'),
            ])
            ->filters([
                SelectFilter::make('agency_id')->label('Agence')
                    ->options(fn (): array => Agency::query()->orderBy('name')->pluck('name', 'id')->all()),
            ])
            ->recordActions([
                Action::make('close')->label('Clôturer')->icon(Heroicon::OutlinedLockClosed)->color('warning')
                    ->visible(fn (CashSession $record): bool => auth()->user()?->can('close', $record) ?? false)
                    ->schema([
                        AmountField::make('counted_amount')->label('Montant compté')->required(),
                        Textarea::make('difference_reason')->label('Motif de l\'écart (obligatoire s\'il y en a un)')->maxLength(500),
                    ])
                    ->modalDescription(fn (CashSession $record): string => 'Montant attendu : '.CashRegister::expected($record)->format()
                        .' (fond + espèces reçues − espèces rendues). Clôturée, la caisse ne change plus.')
                    ->action(function (CashSession $record, array $data): void {
                        BillingScreens::perform(fn (User $actor) => app(CashRegister::class)->close($record, $data['counted_amount'], $data['difference_reason'] ?? null, $actor), 'Caisse clôturée.');
                    }),
            ])
            ->toolbarActions([]);
    }

    public static function getPages(): array
    {
        return [
            'index' => ListCashSessions::route('/'),
        ];
    }
}
