<?php

declare(strict_types=1);

namespace App\Filament\Resources\Vehicles\RelationManagers;

use App\Domain\Statistics\MonthlyVehicleKpis;
use App\Domain\Statistics\VehicleProfitabilitySheet;
use App\Models\KpiMonthlyVehicle;
use App\Models\Vehicle;
use App\Support\Money\Money;
use App\Support\Ui\Format;
use App\Support\Ui\StatisticsView;
use Carbon\CarbonImmutable;
use Filament\Actions\Action;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/**
 * Onglet « Charges et rentabilité » de la fiche du véhicule (BO-Vehicule-Fiche, avenant
 * « Évolutions du parc », lot E1) : marge mois par mois sur 24 mois, lue dans l'agrégat des
 * statistiques, et détail d'un mois (factures, avoirs, dépenses, échéances, charges
 * estimées). Lecture seule ; mêmes droits que la rentabilité des statistiques.
 */
class ProfitabilityRelationManager extends RelationManager
{
    protected static string $relationship = 'kpiMonths';

    protected static ?string $title = 'Charges et rentabilité';

    protected static ?string $modelLabel = 'mois';

    public static function canViewForRecord(Model $ownerRecord, string $pageClass): bool
    {
        return VehicleProfitabilitySheet::visibleTo(auth()->user());
    }

    public function isReadOnly(): bool
    {
        return true;
    }

    public function table(Table $table): Table
    {
        /** @var Vehicle $vehicle */
        $vehicle = $this->getOwnerRecord();
        $sheet = app(VehicleProfitabilitySheet::class);
        $first = MonthlyVehicleKpis::monthStart(CarbonImmutable::now())->subMonthsNoOverflow(VehicleProfitabilitySheet::MONTHS - 1);
        $money = fn (string $key): \Closure => fn (KpiMonthlyVehicle $record): string => Format::money(VehicleProfitabilitySheet::monthRow($record)[$key]);

        return $table
            ->modifyQueryUsing(fn (Builder $query) => $query->where('month', '>=', $first->toDateString()))
            ->defaultSort('month', 'desc')
            ->paginated([12, 24])
            ->defaultPaginationPageOption(12)
            ->header(view('filament.vehicles.profitability-months', ['months' => $sheet->months($vehicle)]))
            ->emptyStateHeading('Aucun mois calculé')
            ->emptyStateDescription('Les statistiques de ce véhicule ne sont pas encore calculées.')
            ->columns([
                TextColumn::make('month')->label('Mois')
                    ->formatStateUsing(fn (CarbonImmutable $state): string => ucfirst($state->locale('fr')->isoFormat('MMMM YYYY'))),
                TextColumn::make('revenue_excl_tax')->label('CA HT')->alignEnd()
                    ->formatStateUsing(fn (Money $state): string => Format::money($state)),
                TextColumn::make('operating')->label('Charges réelles')->alignEnd()->state($money('operating')),
                TextColumn::make('estimated')->label('Charges estimées')->alignEnd()->state($money('estimated')),
                TextColumn::make('margin')->label('Marge')->alignEnd()->weight('semibold')
                    ->state(fn (KpiMonthlyVehicle $record): string => StatisticsView::signedMoney(VehicleProfitabilitySheet::monthRow($record)['margin']))
                    ->color(fn (KpiMonthlyVehicle $record): ?string => match (true) {
                        VehicleProfitabilitySheet::monthRow($record)['margin']->isNegative() => 'warning',
                        VehicleProfitabilitySheet::monthRow($record)['margin']->isPositive() => 'success',
                        default => null,
                    }),
                TextColumn::make('rented_days')->label('Jours loués')->alignEnd(),
                TextColumn::make('km_driven')->label('Kilomètres')->alignEnd()
                    ->formatStateUsing(fn (int $state): string => Format::km($state)),
            ])
            ->headerActions([])
            ->recordActions([
                Action::make('detail')->label('Détail')
                    ->modalHeading(fn (KpiMonthlyVehicle $record): string => 'Détail de '.$record->month->locale('fr')->isoFormat('MMMM YYYY'))
                    ->modalContent(fn (KpiMonthlyVehicle $record) => view('filament.vehicles.profitability-month', [
                        'detail' => $sheet->monthDetail($vehicle, $record->month),
                        'aggregate' => VehicleProfitabilitySheet::monthRow($record),
                    ]))
                    ->modalSubmitAction(false)
                    ->modalCancelActionLabel('Fermer'),
            ])
            ->toolbarActions([]);
    }
}
