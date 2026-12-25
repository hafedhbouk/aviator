<?php

declare(strict_types=1);

namespace App\Filament\Resources\Transfers\Pages;

use App\Domain\Transfers\Actions\RequestTransfer;
use App\Enums\VehicleStatus;
use App\Filament\Resources\MaintenanceOrders\MaintenanceScreens;
use App\Filament\Resources\Transfers\TransferResource;
use App\Filament\Resources\Vehicles\VehicleResource;
use App\Models\Agency;
use App\Models\Reservation;
use App\Models\User;
use App\Models\Vehicle;
use Carbon\CarbonImmutable;
use Filament\Actions\Action;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Resources\Pages\CreateRecord;
use Filament\Schemas\Components\Grid;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Text;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Validator;

/**
 * Demande de transfert (lot E7, Q138) : l'agence qui a besoin du véhicule le choisit parmi
 * ceux des autres agences (tout le parc est proposé, sans donnée client), avec un motif, la
 * date souhaitée et la distance du trajet ; le super admin accorde.
 */
class CreateTransfer extends CreateRecord
{
    protected static string $resource = TransferResource::class;

    protected static bool $canCreateAnother = false;

    public function getTitle(): string
    {
        return 'Demander un transfert';
    }

    /**
     * @return array<string, string>
     */
    public function getBreadcrumbs(): array
    {
        return [VehicleResource::getUrl() => 'Parc', TransferResource::getUrl() => 'Transferts', 'Nouvelle demande'];
    }

    protected function fillForm(): void
    {
        $actor = auth()->user();
        $agencies = $actor instanceof User ? $actor->authorizedAgencyIds() : [];

        $this->form->fill([
            'to_agency_id' => count($agencies) === 1 ? $agencies[0] : null,
            'needed_on' => CarbonImmutable::today((string) config('app.timezone'))->addDay()->toDateString(),
            ...$this->fromShortage($actor instanceof User ? $actor : null),
        ]);
    }

    /**
     * Préremplissage depuis le manque de véhicules du planning (lot C5a) : véhicule, agence qui en a
     * besoin, date et motif, lus dans le lien et repris seulement s'ils sont valables pour
     * l'utilisateur. Rien n'est enregistré ici : RequestTransfer refait tous les contrôles.
     *
     * @return array<string, mixed>
     */
    private function fromShortage(?User $actor): array
    {
        $query = request()->query();
        $values = [];
        $toAgencyId = filter_var($query['to_agency_id'] ?? null, FILTER_VALIDATE_INT);

        if ($actor === null || $toAgencyId === false || ! $actor->canActOnAgency($toAgencyId)) {
            return [];
        }

        $values['to_agency_id'] = $toAgencyId;
        $vehicleId = filter_var($query['vehicle_id'] ?? null, FILTER_VALIDATE_INT);

        if ($vehicleId !== false && Vehicle::query()->withoutGlobalScopes()->whereKey($vehicleId)->where('current_agency_id', '!=', $toAgencyId)->exists()) {
            $values['vehicle_id'] = $vehicleId;
        }

        if (Validator::make(['needed_on' => $query['needed_on'] ?? null], ['needed_on' => ['required', 'string', 'date_format:Y-m-d', 'after_or_equal:today']])->passes()) {
            $values['needed_on'] = $query['needed_on'];
        }

        $number = is_string($query['reservation'] ?? null) ? $query['reservation'] : null;

        if ($number !== null && Reservation::query()->where('number', $number)->where('agency_id', $toAgencyId)->exists()) {
            $values['reason'] = "Réservation {$number} sans véhicule libre (manque signalé au planning).";
        }

        return $values;
    }

    public function form(Schema $schema): Schema
    {
        return $schema->components([
            Grid::make(['default' => 1, 'xl' => 3])->columnSpanFull()->schema([
                Section::make('Demande')->columnSpan(['default' => 1, 'xl' => 2])->columns(['default' => 1, 'md' => 2])->schema([
                    Select::make('to_agency_id')->label('Agence qui a besoin du véhicule')->required()->live()
                        ->options(fn (): array => Agency::query()->whereIn('id', auth()->user()?->authorizedAgencyIds() ?? [])->orderBy('name')->pluck('name', 'id')->all()),
                    DatePicker::make('needed_on')->label('Souhaité pour le')->required()->minDate(today()),
                    // Tout le parc, hors agence demandeuse : un véhicule d'une autre agence n'est pas dans la portée de l'agent.
                    Select::make('vehicle_id')->label('Véhicule d’une autre agence')->required()->searchable()->columnSpanFull()
                        ->options(fn (Get $get): array => Vehicle::query()->withoutGlobalScopes()->with('currentAgency')
                            ->where('status', '!=', VehicleStatus::Retired->value)
                            ->when(filled($get('to_agency_id')), fn ($query) => $query->where('current_agency_id', '!=', (int) $get('to_agency_id')))
                            ->orderBy('current_agency_id')->orderBy('plate_number')->get()
                            ->mapWithKeys(fn (Vehicle $vehicle): array => [$vehicle->id => $vehicle->label().' · '.($vehicle->currentAgency->name ?? '—').' · '.$vehicle->status->label()])
                            ->all()),
                    TextInput::make('distance_km')->label('Distance du trajet (km)')->required()->integer()->minValue(1)->maxValue(2000),
                    Textarea::make('reason')->label('Motif')->required()->minLength(5)->maxLength(500)->rows(3)->columnSpanFull()
                        ->helperText('Ce qui manque à l’agence : catégorie, dates, réservations à servir.'),
                ]),
                Section::make('Ensuite')->columnSpan(1)->schema([
                    Text::make('Le super admin reçoit la demande et l’accorde ou la refuse.'),
                    Text::make('Accordé, l’agence de départ remet le véhicule au convoyeur (salarié ou prestataire) : kilométrage, carburant et photos.'),
                    Text::make('Pendant le trajet, le véhicule est « Transfert » dans le planning et ne peut pas être loué.'),
                    Text::make('À la réception, il change d’agence ; un écart de kilométrage avec la distance prévue est signalé.'),
                ]),
            ]),
        ]);
    }

    /**
     * @param  array<string, mixed>  $data
     */
    protected function handleRecordCreation(array $data): Model
    {
        /** @var User $actor */
        $actor = auth()->user();

        return MaintenanceScreens::run(fn () => app(RequestTransfer::class)->handle($data, $actor));
    }

    protected function getCreateFormAction(): Action
    {
        return parent::getCreateFormAction()->label('Envoyer la demande');
    }

    protected function getRedirectUrl(): string
    {
        return TransferResource::getUrl('view', ['record' => $this->getRecord()]);
    }

    protected function getCreatedNotificationTitle(): ?string
    {
        return 'Demande envoyée au super admin.';
    }
}
