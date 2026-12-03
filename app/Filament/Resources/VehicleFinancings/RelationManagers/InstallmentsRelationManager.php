<?php

namespace App\Filament\Resources\VehicleFinancings\RelationManagers;

use App\Domain\Fleet\Exceptions\FleetException;
use App\Domain\Fleet\Financing\Actions\MarkInstallmentPaid;
use App\Enums\FinancingType;
use App\Models\FinancingInstallment;
use App\Models\User;
use App\Support\Money\Money;
use Carbon\CarbonImmutable;
use Filament\Actions\Action;
use Filament\Forms\Components\DatePicker;
use Filament\Notifications\Notification;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Support\Exceptions\Halt;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\TernaryFilter;
use Filament\Tables\Table;

/**
 * Échéancier (B-12) : généré par le domaine, jamais saisi ; pointage des paiements.
 */
class InstallmentsRelationManager extends RelationManager
{
    protected static string $relationship = 'installments';

    protected static ?string $title = 'Échéancier (B-12)';

    protected static ?string $modelLabel = 'échéance';

    public function isReadOnly(): bool
    {
        return false;
    }

    public function table(Table $table): Table
    {
        $money = fn (?Money $state): string => $state?->format() ?? '—';

        return $table
            ->defaultSort('sequence')
            ->paginated([12, 24, 60])
            ->columns([
                TextColumn::make('sequence')->label('N°')
                    ->formatStateUsing(fn (int $state): string => $state.' / '.$this->getOwnerRecord()->getAttribute('installments_count')),
                TextColumn::make('due_date')->label('Échéance')->date('d/m/Y'),
                TextColumn::make('amount_excl_tax')->label('Montant HT')->formatStateUsing($money)->alignEnd(),
                TextColumn::make('amount_incl_tax')->label('Montant TTC')->formatStateUsing($money)->alignEnd()->visibleFrom('md'),
                TextColumn::make('interest_amount')->label('Dont intérêts')->formatStateUsing($money)->placeholder('—')->alignEnd()
                    ->visible(fn (): bool => $this->getOwnerRecord()->getAttribute('type') === FinancingType::Credit),
                TextColumn::make('charge_month')->label('Mois d\'imputation')->date('m/Y')->visibleFrom('lg')
                    ->tooltip('Chaque échéance est imputée une seule fois à son mois dans les charges du véhicule (RG-17).'),
                TextColumn::make('status')->label('Statut')->badge()
                    ->state(fn (FinancingInstallment $record): string => $record->paid_on === null ? '○ À payer' : '● Payé')
                    ->color(fn (FinancingInstallment $record): string => $record->paid_on === null ? 'gray' : 'success'),
                TextColumn::make('paid_on')->label('Pointage')->date('d/m/Y')->prefix('Pointé le ')->placeholder('—'),
            ])
            ->filters([
                TernaryFilter::make('paid_on')->label('Payée')->nullable(),
            ])
            ->headerActions([])
            ->recordActions([
                Action::make('markPaid')
                    ->label(fn (FinancingInstallment $record): string => $record->paid_on === null ? 'Marquer comme payé' : 'Corriger')
                    ->button()->color(fn (FinancingInstallment $record): string => $record->paid_on === null ? 'primary' : 'gray')
                    ->modalHeading('Pointer le paiement de l’échéance')
                    ->schema([DatePicker::make('paid_on')->label('Date de paiement (vide : non payée)')->maxDate(now())])
                    ->fillForm(fn (FinancingInstallment $record): array => ['paid_on' => $record->paid_on?->toDateString() ?? now()->toDateString()])
                    ->action(function (FinancingInstallment $record, array $data): void {
                        /** @var User $actor */
                        $actor = auth()->user();

                        try {
                            app(MarkInstallmentPaid::class)->handle($record, empty($data['paid_on']) ? null : CarbonImmutable::parse((string) $data['paid_on']), $actor);
                        } catch (FleetException $exception) {
                            Notification::make()->danger()->title($exception->getMessage())->send();

                            throw new Halt;
                        }
                    }),
            ])
            ->toolbarActions([]);
    }
}
