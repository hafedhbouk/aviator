<?php

namespace App\Filament\Resources\Contracts\Tables;

use App\Enums\ContractStatus;
use App\Filament\Resources\Contracts\ContractResource;
use App\Filament\Tables\StatusColumn;
use App\Filament\Tables\VehicleColumn;
use App\Models\Agency;
use App\Models\Contract;
use App\Support\Money\Money;
use App\Support\Ui\Format;
use App\Support\Ui\PresentsStatus;
use App\Support\Ui\StatusPresenter;
use Filament\Actions\Action;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;

/**
 * Liste des contrats des agences de l'utilisateur (RG-13), BO-Contrat-Liste. Nom du client
 * seulement (D13 : aucune coordonnée), aucune suppression, aucun export. Action de ligne :
 * « Reprendre » (brouillon), « Enregistrer le retour » (en cours ou en retard), « Voir le contrat ».
 */
class ContractsTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn ($query) => $query->with(['customer', 'vehicle.category', 'agency']))
            ->defaultSort('starts_at', 'desc')
            ->defaultPaginationPageOption(25)
            ->recordClasses(fn (Contract $record): ?string => $record->status === ContractStatus::Active && $record->ends_at->isPast() ? 'bg-row-late' : null)
            ->columns([
                TextColumn::make('number')->label('N°')->searchable()->sortable()
                    ->weight('semibold')->color('primary')->extraAttributes(['class' => 'av-tabular']),
                TextColumn::make('customer_name')->label('Client')
                    ->state(fn (Contract $record): string => $record->customer->displayName()),
                VehicleColumn::make('vehicle')->visibleFrom('md'),
                TextColumn::make('starts_at')->label('Période')->sortable()
                    ->formatStateUsing(fn (Contract $record): string => Format::dateTime($record->starts_at))
                    ->description(fn (Contract $record): string => '→ '.Format::dateTime($record->ends_at))
                    ->extraAttributes(['class' => 'av-tabular']),
                TextColumn::make('total_amount')->label('Montant HT')->alignEnd()->visibleFrom('xl')
                    ->formatStateUsing(fn (?Money $state): string => Format::money($state))
                    ->extraAttributes(['class' => 'av-tabular']),
                TextColumn::make('agency.name')->label('Agence')->visibleFrom('xl'),
                StatusColumn::make('status', 'Statut', fn (Contract $record): PresentsStatus => StatusPresenter::contract($record)),
            ])
            ->filters([
                SelectFilter::make('agency_id')->label('Agence')
                    ->options(fn (): array => Agency::query()->orderBy('name')->pluck('name', 'id')->all()),
            ])
            ->recordActions([
                Action::make('lineAction')
                    ->label(fn (Contract $record): string => match ($record->status) {
                        ContractStatus::Draft => 'Reprendre',
                        ContractStatus::Active => 'Enregistrer le retour',
                        default => 'Voir le contrat',
                    })
                    ->button()->size('sm')
                    ->color(fn (Contract $record): string => $record->status === ContractStatus::Active ? 'primary' : 'gray')
                    ->url(fn (Contract $record): string => $record->status === ContractStatus::Active
                        && (auth()->user()?->can('update', $record) ?? false)
                        ? ContractResource::getUrl('inspect', ['record' => $record, 'type' => 'return'])
                        : ContractResource::getUrl('view', ['record' => $record])),
            ])
            ->toolbarActions([]);
    }
}
