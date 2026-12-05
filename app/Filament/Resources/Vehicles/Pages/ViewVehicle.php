<?php

namespace App\Filament\Resources\Vehicles\Pages;

use App\Domain\Fleet\Actions\CorrectMileage;
use App\Domain\Fleet\Actions\EndMaintenance;
use App\Domain\Fleet\Actions\RecordMileage;
use App\Domain\Fleet\Actions\RetireVehicle;
use App\Domain\Fleet\Exceptions\FleetException;
use App\Domain\Fleet\Exceptions\IllegalVehicleTransition;
use App\Domain\Maintenance\Actions\SetVehicleAside;
use App\Enums\RetirementReason;
use App\Enums\UnavailabilityReason;
use App\Enums\VehicleStatus;
use App\Filament\Forms\AmountField;
use App\Filament\Resources\Incidents\IncidentResource;
use App\Filament\Resources\MaintenanceOrders\MaintenanceScreens;
use App\Filament\Resources\Vehicles\VehicleResource;
use App\Models\Incident;
use App\Models\User;
use App\Models\Vehicle;
use App\Models\VehicleUnavailability;
use App\Support\Authorization\Permission;
use Filament\Actions\Action;
use Filament\Actions\ActionGroup;
use Filament\Actions\EditAction;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\ViewRecord;
use Filament\Support\Exceptions\Halt;
use Filament\Support\Icons\Heroicon;
use Illuminate\Contracts\View\View;

class ViewVehicle extends ViewRecord
{
    protected static string $resource = VehicleResource::class;

    /**
     * Bandeau de BO-Vehicule-Fiche : image, modèle, statut, immatriculation, actions.
     */
    public function getHeader(): ?View
    {
        return view('filament.vehicles.header', ['vehicle' => $this->getRecord(), 'actions' => $this->getCachedHeaderActions()]);
    }

    /**
     * Synthèse et relations (documents, statuts, kilométrage) en onglets (BO-Vehicule-Fiche).
     */
    public function hasCombinedRelationManagerTabsWithContent(): bool
    {
        return true;
    }

    public function getContentTabLabel(): ?string
    {
        return 'Synthèse';
    }

    private static function openAside(Vehicle $vehicle): ?VehicleUnavailability
    {
        return VehicleUnavailability::query()->where('vehicle_id', $vehicle->id)->whereNull('ends_at')->latest('starts_at')->first();
    }

    protected function getHeaderActions(): array
    {
        $actions = [
            EditAction::make()
                ->visible(fn (Vehicle $record): bool => $record->status !== VehicleStatus::Retired && (auth()->user()?->can('update', $record) ?? false)),
            Action::make('recordMileage')
                ->label('Relever le kilométrage')
                ->icon(Heroicon::OutlinedPlusCircle)
                ->visible(fn (Vehicle $record): bool => $record->status !== VehicleStatus::Retired && (auth()->user()?->can('update', $record) ?? false))
                ->schema(fn (Vehicle $record): array => [
                    TextInput::make('mileage')->label('Kilométrage (km)')->required()->integer()
                        ->minValue($record->mileage)->maxValue(RecordMileage::MAX_MILEAGE)
                        ->helperText('Dernier relevé : '.number_format($record->mileage, 0, ',', ' ').' km. Une baisse passe par une correction.'),
                ])
                ->action(function (Vehicle $record, array $data): void {
                    $this->mileageAction(fn (User $actor) => app(RecordMileage::class)->handle($record, (int) $data['mileage'], $actor));
                }),
            Action::make('correctMileage')
                ->label('Corriger le kilométrage')
                ->icon(Heroicon::OutlinedPencilSquare)
                ->color('warning')
                ->visible(fn (Vehicle $record): bool => $record->status !== VehicleStatus::Retired && (auth()->user()?->can('update', $record) ?? false))
                ->modalDescription('Correction tracée : la valeur précédente et le motif sont conservés dans l\'historique.')
                ->schema([
                    TextInput::make('mileage')->label('Kilométrage corrigé (km)')->required()->integer()
                        ->minValue(0)->maxValue(RecordMileage::MAX_MILEAGE),
                    Textarea::make('reason')->label('Motif')->required()->minLength(CorrectMileage::MIN_REASON_LENGTH)->maxLength(255)
                        ->placeholder('Erreur de saisie au retour du contrat…'),
                ])
                ->action(function (Vehicle $record, array $data): void {
                    $this->mileageAction(fn (User $actor) => app(CorrectMileage::class)->handle($record, (int) $data['mileage'], (string) $data['reason'], $actor));
                }),
            Action::make('endMaintenance')
                ->label('Fin d\'intervention')
                ->icon(Heroicon::OutlinedWrenchScrewdriver)
                ->color('success')
                ->visible(fn (Vehicle $record): bool => $record->status === VehicleStatus::Maintenance
                    && (auth()->user()?->hasPermissionTo(Permission::FleetManage->value) ?? false))
                ->modalDescription('Le véhicule redevient « Disponible ». Les ordres de maintenance arrivent en phase 8 (D47).')
                ->schema([
                    Textarea::make('reason')->label('Intervention réalisée (obligatoire)')->required()
                        ->minLength(EndMaintenance::MIN_REASON_LENGTH)->maxLength(255),
                ])
                ->action(function (Vehicle $record, array $data): void {
                    /** @var User $actor */
                    $actor = auth()->user();

                    try {
                        app(EndMaintenance::class)->handle($record, (string) $data['reason'], $actor);
                    } catch (FleetException|IllegalVehicleTransition $exception) {
                        Notification::make()->danger()->title($exception->getMessage())->send();

                        throw new Halt;
                    }

                    Notification::make()->success()->title('Véhicule de nouveau disponible.')->send();
                    $this->refreshFormData(['status_label']);
                }),
            Action::make('declareIncident')
                ->label('Déclarer un sinistre')
                ->icon(Heroicon::OutlinedExclamationTriangle)
                ->visible(fn (Vehicle $record): bool => $record->status !== VehicleStatus::Retired && (auth()->user()?->can('create', Incident::class) ?? false))
                ->url(fn (Vehicle $record): string => IncidentResource::getUrl('create', ['vehicle' => $record->id])),
            Action::make('setAside')
                ->label('Mettre à l’écart')
                ->icon(Heroicon::OutlinedNoSymbol)
                ->color('warning')
                ->visible(fn (Vehicle $record): bool => in_array($record->status, [VehicleStatus::Available, VehicleStatus::Reserved, VehicleStatus::Unavailable], true)
                    && (auth()->user()?->can('create', VehicleUnavailability::class) ?? false))
                ->modalDescription('Le véhicule passe « Indisponible » jusqu’à la levée (G-07) ; les réservations à venir restent à réaffecter.')
                ->schema([
                    Select::make('reason')->label('Motif')->required()
                        ->options(collect(UnavailabilityReason::cases())->mapWithKeys(fn (UnavailabilityReason $r): array => [$r->value => $r->label()])->all()),
                    Textarea::make('notes')->label('Précisions')->required()->minLength(SetVehicleAside::MIN_NOTES_LENGTH)->maxLength(2000),
                ])
                ->action(function (Vehicle $record, array $data): void {
                    /** @var User $actor */
                    $actor = auth()->user();
                    MaintenanceScreens::run(fn () => app(SetVehicleAside::class)->handle($record, $data, $actor));
                    Notification::make()->success()->title('Véhicule mis à l’écart.')->send();
                    $this->refreshFormData(['status_label']);
                }),
            Action::make('endAside')
                ->label('Lever la mise à l’écart')
                ->icon(Heroicon::OutlinedCheckCircle)
                ->color('success')
                ->visible(fn (Vehicle $record): bool => self::openAside($record) !== null
                    && (auth()->user()?->can('update', self::openAside($record)) ?? false))
                ->requiresConfirmation()
                ->modalDescription('Le véhicule redevient « Disponible » si plus rien ne l’immobilise (sinistre ouvert, documents).')
                ->action(function (Vehicle $record): void {
                    /** @var User $actor */
                    $actor = auth()->user();
                    $aside = self::openAside($record);

                    if ($aside !== null) {
                        MaintenanceScreens::run(fn () => app(SetVehicleAside::class)->end($aside, $actor));
                        Notification::make()->success()->title('Mise à l’écart levée.')->send();
                        $this->refreshFormData(['status_label']);
                    }
                }),
            Action::make('retire')
                ->label('Sortir du parc')
                ->icon(Heroicon::OutlinedArchiveBoxArrowDown)
                ->color('danger')
                ->requiresConfirmation()
                ->modalDescription('La sortie du parc est définitive : le véhicule ne pourra plus être loué ni modifié.')
                ->visible(fn (Vehicle $record): bool => $record->status !== VehicleStatus::Retired && (auth()->user()?->can('update', $record) ?? false))
                ->schema([
                    DatePicker::make('retired_on')->label('Date de sortie')->required()->maxDate(now()),
                    Select::make('retirement_reason')->label('Motif')->required()
                        ->options(collect(RetirementReason::cases())->mapWithKeys(fn (RetirementReason $r): array => [$r->value => $r->label()])->all()),
                    AmountField::make('disposal_amount')->label('Prix de cession (pour information)'),
                ])
                ->action(function (Vehicle $record, array $data): void {
                    /** @var User $actor */
                    $actor = auth()->user();

                    try {
                        app(RetireVehicle::class)->handle($record, $data, $actor);
                    } catch (FleetException|IllegalVehicleTransition $exception) {
                        Notification::make()->danger()->title($exception->getMessage())->send();

                        throw new Halt;
                    }

                    Notification::make()->success()->title('Véhicule sorti du parc.')->send();
                    $this->refreshFormData(['status_label']);
                }),
        ];

        // « Modifier » au premier niveau ; le reste dans « Plus d'actions » (sortie du parc,
        // correction de kilométrage : BO-Vehicule-Fiche). Visibilité et logique inchangées.
        $primary = array_values(array_filter($actions, fn (Action $action): bool => in_array($action->getName(), ['edit', 'recordMileage'], true)));
        $more = array_values(array_filter($actions, fn (Action $action): bool => ! in_array($action->getName(), ['edit', 'recordMileage'], true)));

        return [...$primary, ActionGroup::make($more)->label('Plus d’actions')->icon(Heroicon::OutlinedEllipsisHorizontal)->button()->color('gray')];
    }

    /**
     * @param  callable(User): mixed  $write
     */
    private function mileageAction(callable $write): void
    {
        /** @var User $actor */
        $actor = auth()->user();

        try {
            $write($actor);
        } catch (FleetException $exception) {
            Notification::make()->danger()->title($exception->getMessage())->send();

            throw new Halt;
        }

        Notification::make()->success()->title('Kilométrage enregistré.')->send();
        $this->record->refresh();
        $this->refreshFormData(['mileage_label']);
    }
}
