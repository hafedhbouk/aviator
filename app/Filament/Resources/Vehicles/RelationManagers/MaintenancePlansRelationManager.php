<?php

declare(strict_types=1);

namespace App\Filament\Resources\Vehicles\RelationManagers;

use App\Domain\Maintenance\Actions\SaveMaintenancePlan;
use App\Domain\Maintenance\Exceptions\MaintenanceException;
use App\Domain\Maintenance\PreventiveDue;
use App\Domain\Maintenance\PreventiveSchedule;
use App\Filament\Resources\MaintenanceOrders\MaintenanceOrderResource;
use App\Filament\Tables\StatusColumn;
use App\Models\MaintenanceOrder;
use App\Models\MaintenancePlan;
use App\Models\User;
use App\Models\Vehicle;
use App\Support\Ui\Format;
use Filament\Actions\Action;
use Filament\Actions\CreateAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Notifications\Notification;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Schemas\Schema;
use Filament\Support\Exceptions\Halt;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Model;

/**
 * Entretiens préventifs du véhicule (G-01, D77) : plan, échéance en km et/ou en date,
 * écart, état (◆ Planifié, ▲ En retard). Plans écrits par SaveMaintenancePlan
 * (maintenance.manage) ; « Planifier l'intervention » ouvre une intervention liée au plan.
 */
class MaintenancePlansRelationManager extends RelationManager
{
    protected static string $relationship = 'maintenancePlans';

    protected static ?string $title = 'Entretiens préventifs';

    protected static ?string $modelLabel = 'plan d\'entretien';

    protected static ?string $pluralModelLabel = 'plans d\'entretien';

    /** @var array<int, PreventiveDue> */
    private array $dues = [];

    public function isReadOnly(): bool
    {
        return false;
    }

    public function form(Schema $schema): Schema
    {
        /** @var Vehicle $vehicle */
        $vehicle = $this->getOwnerRecord();

        return $schema
            ->columns(2)
            ->components([
                TextInput::make('label')->label('Libellé')->required()->minLength(3)->maxLength(120)
                    ->placeholder('Vidange et filtres')->columnSpanFull(),
                TextInput::make('interval_km')->label('Intervalle (km)')->integer()->minValue(1)->maxValue(SaveMaintenancePlan::MAX_INTERVAL_KM)
                    ->helperText('Kilométrage, date, ou les deux : la première échéance atteinte compte.'),
                TextInput::make('interval_months')->label('Intervalle (mois)')->integer()->minValue(1)->maxValue(SaveMaintenancePlan::MAX_INTERVAL_MONTHS),
                TextInput::make('last_done_mileage')->label('Kilométrage du dernier entretien')->integer()->minValue(0)
                    ->default($vehicle->mileage),
                DatePicker::make('last_done_on')->label('Date du dernier entretien')->maxDate(now())
                    ->default(now()->toDateString()),
                Toggle::make('active')->label('Plan actif')->default(true)->columnSpanFull(),
            ]);
    }

    public function table(Table $table): Table
    {
        return $table
            ->defaultSort('label')
            ->columns([
                TextColumn::make('label')->label('Entretien'),
                TextColumn::make('interval')->label('Intervalle')
                    ->state(fn (MaintenancePlan $record): string => self::intervalLabel($record))
                    ->description(fn (MaintenancePlan $record): string => 'depuis '.self::lastDoneLabel($record)),
                TextColumn::make('due')->label('Échéance')
                    ->state(fn (MaintenancePlan $record): string => $this->due($record)->dueLabel())
                    ->description(fn (MaintenancePlan $record): string => $this->due($record)->gapLabel()),
                StatusColumn::make('state', 'État', fn (MaintenancePlan $record) => $this->due($record)->state()),
            ])
            ->headerActions([
                CreateAction::make()
                    ->label('Ajouter un plan d\'entretien')
                    ->using(fn (array $data): MaintenancePlan => $this->save(null, $data)),
            ])
            ->recordActions([
                Action::make('schedule')
                    ->label('Planifier l\'intervention')
                    ->icon('heroicon-o-wrench-screwdriver')
                    ->visible(fn (MaintenancePlan $record): bool => $record->active && (auth()->user()?->can('create', MaintenanceOrder::class) ?? false))
                    ->url(fn (MaintenancePlan $record): string => MaintenanceOrderResource::getUrl('create', ['vehicle' => $record->vehicle_id, 'plan' => $record->id])),
                EditAction::make()
                    ->using(fn (Model $record, array $data): MaintenancePlan => $this->save($record instanceof MaintenancePlan ? $record : null, $data)),
            ])
            ->toolbarActions([]);
    }

    public static function intervalLabel(MaintenancePlan $plan): string
    {
        return implode(' ou ', array_filter([
            $plan->interval_km !== null ? Format::km($plan->interval_km) : null,
            $plan->interval_months !== null ? "{$plan->interval_months} mois" : null,
        ])) ?: '—';
    }

    public static function lastDoneLabel(MaintenancePlan $plan): string
    {
        return implode(' · ', array_filter([
            $plan->last_done_mileage !== null ? Format::km($plan->last_done_mileage) : null,
            $plan->last_done_on !== null ? Format::date($plan->last_done_on) : null,
        ])) ?: '—';
    }

    private function due(MaintenancePlan $plan): PreventiveDue
    {
        /** @var Vehicle $vehicle */
        $vehicle = $this->getOwnerRecord();

        return $this->dues[$plan->id] ??= app(PreventiveSchedule::class)->for($plan, $vehicle);
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private function save(?MaintenancePlan $plan, array $data): MaintenancePlan
    {
        /** @var Vehicle $vehicle */
        $vehicle = $this->getOwnerRecord();
        /** @var User $actor */
        $actor = auth()->user();

        try {
            return app(SaveMaintenancePlan::class)->handle($vehicle, $plan, $data, $actor);
        } catch (MaintenanceException $exception) {
            Notification::make()->danger()->title($exception->getMessage())->send();

            throw new Halt;
        }
    }
}
