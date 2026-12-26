<?php

declare(strict_types=1);

namespace App\Filament\Resources\Expenses;

use App\Domain\Expenses\Actions\CancelExpense;
use App\Enums\ExpenseNature;
use App\Enums\ExpenseStatus;
use App\Filament\Concerns\FrenchTitles;
use App\Filament\Resources\Expenses\Pages\ListExpenses;
use App\Filament\Resources\MaintenanceOrders\MaintenanceScreens;
use App\Filament\Tables\StatusColumn;
use App\Models\Expense;
use App\Models\User;
use App\Models\Vehicle;
use App\Support\Money\Money;
use App\Support\Ui\Format;
use App\Support\Ui\PresentsStatus;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Forms\Components\Textarea;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;

/**
 * Dépenses et fournisseurs (BO-Depenses, G-04, G-05) : admin et super admin
 * (expenses.manage, D70). Saisie par RecordExpense, annulation motivée par CancelExpense ;
 * aucune modification ni suppression (RG-17).
 */
class ExpenseResource extends Resource
{
    use FrenchTitles;

    protected static ?string $model = Expense::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedReceiptPercent;

    protected static ?string $modelLabel = 'dépense';

    protected static ?string $pluralModelLabel = 'dépenses';

    protected static ?string $navigationLabel = 'Dépenses et fournisseurs';

    protected static ?string $slug = 'parc/depenses';

    protected static bool $isGloballySearchable = false;

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('spent_on', 'desc')
            ->heading('Dépenses de la période')
            ->columns([
                TextColumn::make('spent_on')->label('Date')->formatStateUsing(fn ($state): string => Format::date($state))->sortable(),
                TextColumn::make('vehicle')->label('Véhicule')
                    ->state(fn (Expense $record): string => $record->vehicle?->label() ?? 'Frais de l\'agence')
                    ->description(fn (Expense $record): ?string => $record->agency->name ?? null)->wrap(),
                TextColumn::make('nature')->label('Nature')->formatStateUsing(fn (ExpenseNature $state): string => $state->label())
                    ->description(fn (Expense $record): ?string => self::origin($record)),
                TextColumn::make('supplier.name')->label('Fournisseur')->placeholder('—')
                    ->description(fn (Expense $record): ?string => $record->document_number)->wrap(),
                TextColumn::make('amount_excl_tax')->label('HT')->formatStateUsing(fn (Money $state): string => Format::money($state))->alignEnd(),
                TextColumn::make('tax_amount')->label('TVA')->formatStateUsing(fn (Money $state): string => Format::money($state))->alignEnd()
                    ->description(fn (Expense $record): string => self::rate($record->tax_rate)),
                TextColumn::make('amount_incl_tax')->label('TTC')->formatStateUsing(fn (Money $state): string => Format::money($state))->alignEnd(),
                // Liste déjà filtrée sur le mois d'imputation : colonne masquée par défaut, pour
                // garder le statut et les actions dans la largeur de la carte (1 440 px).
                TextColumn::make('charge_month')->label('Imputation')->formatStateUsing(fn ($state): string => $state->format('m/Y'))
                    ->toggleable(isToggledHiddenByDefault: true),
                StatusColumn::make('status', 'Statut', fn (Expense $record): PresentsStatus => $record->status),
            ])
            ->filters([
                // Dépenses d'un véhicule (avenant « Évolutions du parc », E1) ; véhicules de la portée de l'utilisateur.
                SelectFilter::make('vehicle_id')->label('Véhicule')
                    ->relationship('vehicle', 'plate_number')
                    ->getOptionLabelFromRecordUsing(fn (Vehicle $record): string => $record->label())
                    ->searchable()->preload(),
                SelectFilter::make('nature')->label('Nature')
                    ->options(collect(ExpenseNature::cases())->mapWithKeys(fn (ExpenseNature $nature): array => [$nature->value => $nature->label()])->all()),
                SelectFilter::make('status')->label('Statut')
                    ->options(collect(ExpenseStatus::cases())->mapWithKeys(fn (ExpenseStatus $status): array => [$status->value => $status->label()])->all()),
            ])
            ->recordActions([
                Action::make('file')->label('Justificatif')->icon(Heroicon::OutlinedPaperClip)->color('gray')->iconButton()
                    ->visible(fn (Expense $record): bool => $record->file_path !== null)
                    ->url(fn (Expense $record): string => route('filament.admin.private-files.expense', ['expense' => $record->id]), shouldOpenInNewTab: true),
                Action::make('cancel')->label('Annuler la dépense')->color('danger')->icon(Heroicon::OutlinedXCircle)->iconButton()
                    ->visible(fn (Expense $record): bool => auth()->user()?->can('cancel', $record) ?? false)
                    ->modalHeading('Annuler la dépense')
                    ->modalDescription('La dépense reste visible mais ne compte plus. Une erreur se corrige par une nouvelle saisie.')
                    ->schema([Textarea::make('reason')->label('Motif')->required()->minLength(CancelExpense::MIN_REASON_LENGTH)->maxLength(500)])
                    ->action(function (Expense $record, array $data): void {
                        /** @var User $actor */
                        $actor = auth()->user();
                        MaintenanceScreens::run(fn (): Expense => app(CancelExpense::class)->handle($record, (string) $data['reason'], $actor));
                        Notification::make()->success()->title('Dépense annulée.')->send();
                    }),
            ])
            ->toolbarActions([]);
    }

    /**
     * Origine de la dépense : intervention, transfert (C5e), document du véhicule ou motif d'annulation.
     */
    private static function origin(Expense $record): ?string
    {
        if ($record->status === ExpenseStatus::Cancelled) {
            return 'Annulée : '.$record->cancellation_reason;
        }

        if ($record->maintenance_order_id !== null) {
            return 'Intervention '.($record->maintenanceOrder->number ?? '');
        }

        if ($record->transfer_id !== null) {
            return 'Transfert '.($record->transfer->number ?? '');
        }

        return $record->vehicle_document_id !== null ? 'Document du véhicule' : $record->description;
    }

    private static function rate(string $rate): string
    {
        return rtrim(rtrim(str_replace('.', ',', $rate), '0'), ',').' %';
    }

    public static function getPages(): array
    {
        return ['index' => ListExpenses::route('/')];
    }
}
