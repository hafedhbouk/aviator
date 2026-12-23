<?php

declare(strict_types=1);

namespace App\Filament\Resources\Fines\Pages;

use App\Domain\Fines\Actions\RecordFine;
use App\Filament\Forms\AmountField;
use App\Filament\Resources\Fines\FineResource;
use App\Filament\Resources\MaintenanceOrders\MaintenanceScreens;
use App\Filament\Resources\Vehicles\VehicleResource;
use App\Models\User;
use App\Models\Vehicle;
use App\Settings\FleetSettings;
use App\Support\Files\PrivateFiles;
use Filament\Actions\Action;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\DateTimePicker;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Resources\Pages\CreateRecord;
use Filament\Schemas\Components\Grid;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Text;
use Filament\Schemas\Schema;
use Illuminate\Database\Eloquent\Model;

/**
 * Nouvelle amende (lot E6) : l'avis est saisi une fois, avec sa pièce ; le contrat, le
 * client et les conducteurs sont retrouvés à l'enregistrement (FineLookup).
 */
class CreateFine extends CreateRecord
{
    protected static string $resource = FineResource::class;

    protected static bool $canCreateAnother = false;

    public function getTitle(): string
    {
        return 'Nouvelle amende';
    }

    /**
     * @return array<string, string>
     */
    public function getBreadcrumbs(): array
    {
        return [VehicleResource::getUrl() => 'Parc', FineResource::getUrl() => 'Amendes', 'Nouvelle amende'];
    }

    protected function fillForm(): void
    {
        $vehicleId = request()->integer('vehicle');

        $this->form->fill(['vehicle_id' => $vehicleId > 0 ? $vehicleId : null]);
    }

    public function form(Schema $schema): Schema
    {
        $settings = app(FleetSettings::class);

        return $schema->components([
            Grid::make(['default' => 1, 'xl' => 3])->columnSpanFull()->schema([
                Section::make('Avis de contravention')->columnSpan(['default' => 1, 'xl' => 2])->columns(['default' => 1, 'md' => 2])->schema([
                    TextInput::make('notice_number')->label('N° de l’avis')->required()->maxLength(64),
                    TextInput::make('authority')->label('Autorité')->required()->maxLength(120)
                        ->helperText('Garde nationale, police municipale…'),
                    Select::make('vehicle_id')->label('Immatriculation')->required()->searchable()->columnSpanFull()
                        ->options(fn (): array => Vehicle::query()->orderBy('plate_number')->get()
                            ->mapWithKeys(fn (Vehicle $vehicle): array => [$vehicle->id => $vehicle->label()])->all()),
                    DateTimePicker::make('offence_at')->label('Date et heure de l’infraction')->required()->seconds(false)->maxDate(now()),
                    TextInput::make('nature')->label('Infraction')->required()->maxLength(120)
                        ->helperText('Excès de vitesse, stationnement, feu rouge…'),
                    TextInput::make('location')->label('Lieu')->maxLength(255)->columnSpanFull(),
                    AmountField::make('amount')->label('Montant')->required(),
                    DatePicker::make('due_on')->label('À payer avant le')->required(),
                    FileUpload::make('file')->label('Avis scanné')->columnSpanFull()
                        ->disk(PrivateFiles::DISK)->directory(PrivateFiles::UPLOAD_DIRECTORY)->visibility('private')
                        ->acceptedFileTypes(array_keys(PrivateFiles::TYPES))->maxSize(intdiv(PrivateFiles::MAX_BYTES, 1024))
                        ->previewable(false)->downloadable(false)->openable(false),
                ]),
                Section::make('Après l’enregistrement')->columnSpan(1)->schema([
                    Text::make('Le contrat en cours au moment de l’infraction, le client et les conducteurs autorisés sont retrouvés d’après la date et l’heure.'),
                    Text::make('À moins de '.$settings->fines_margin_hours.' h d’un départ ou d’un retour, une vérification est demandée.'),
                    Text::make('Hors location, l’amende revient à l’agence qui détenait le véhicule.'),
                    Text::make('Une alerte part au siège '.$settings->fines_alert_days.' jours avant l’échéance de paiement.'),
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

        return MaintenanceScreens::run(fn () => app(RecordFine::class)->handle($data, $actor));
    }

    protected function getCreateFormAction(): Action
    {
        return parent::getCreateFormAction()->label('Enregistrer l’amende');
    }

    protected function getRedirectUrl(): string
    {
        return FineResource::getUrl('view', ['record' => $this->getRecord()]);
    }

    protected function getCreatedNotificationTitle(): ?string
    {
        return 'Amende enregistrée : vérifiez le conducteur retrouvé.';
    }
}
