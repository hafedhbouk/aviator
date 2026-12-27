<?php

declare(strict_types=1);

namespace App\Filament\Resources\Incidents\Pages;

use App\Domain\Maintenance\Actions\DeclareIncident;
use App\Domain\Transfers\TransferDamages;
use App\Enums\VehicleStatus;
use App\Filament\Forms\AmountField;
use App\Filament\Resources\Incidents\IncidentResource;
use App\Filament\Resources\MaintenanceOrders\MaintenanceOrderResource;
use App\Filament\Resources\MaintenanceOrders\MaintenanceScreens;
use App\Models\Contract;
use App\Models\DamageFile;
use App\Models\Supplier;
use App\Models\Transfer;
use App\Models\User;
use App\Models\Vehicle;
use App\Support\Authorization\Permission;
use App\Support\Files\PrivateFiles;
use App\Support\Money\AmountInput;
use Carbon\CarbonImmutable;
use Filament\Actions\Action;
use Filament\Forms\Components\DateTimePicker;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\Hidden;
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

/**
 * Déclarer un sinistre (BO-Sinistre, G-06) : véhicule et circonstances, constat et tiers,
 * assurance et montants ; à droite, les conséquences (D69, D76). Enregistré par
 * DeclareIncident ; le montant estimé n'est proposé qu'au siège (D70).
 */
class CreateIncident extends CreateRecord
{
    protected static string $resource = IncidentResource::class;

    protected static bool $canCreateAnother = false;

    public function getTitle(): string
    {
        return 'Déclarer un sinistre';
    }

    public function getSubheading(): ?string
    {
        $actor = auth()->user();

        return $actor instanceof User && ! $actor->can(Permission::MaintenanceManage->value)
            ? 'Déclaration autorisée pour les véhicules de votre agence.'
            : null;
    }

    /**
     * @return array<string, string>
     */
    public function getBreadcrumbs(): array
    {
        return [MaintenanceOrderResource::getUrl() => 'Maintenance et sinistres', 'Nouveau sinistre'];
    }

    protected function fillForm(): void
    {
        $contract = request()->integer('contract') > 0 ? Contract::query()->find(request()->integer('contract')) : null;
        // C5d, TODO(Q154) : sinistre déclaré par le siège depuis un transfert reçu (contrôlé par DeclareIncident).
        $transfer = request()->integer('transfer') > 0 ? Transfer::query()->find(request()->integer('transfer')) : null;
        $transfer = $transfer !== null && (auth()->user()?->can(Permission::FleetManage->value) ?? false) ? $transfer : null;
        $vehicleId = $contract !== null ? $contract->vehicle_id : ($transfer !== null ? $transfer->vehicle_id : (request()->integer('vehicle') ?: null));
        $vehicle = $vehicleId !== null ? Vehicle::query()->find($vehicleId) : null;
        $now = CarbonImmutable::now()->timezone((string) config('app.timezone'))->startOfMinute();

        $this->form->fill([
            'vehicle_id' => $vehicle?->id,
            'contract_id' => $contract?->id,
            'transfer_id' => $transfer?->id,
            'occurred_at' => ($transfer?->arrived_at?->timezone((string) config('app.timezone'))->startOfMinute() ?? $now)->toDateTimeString(),
            'location' => $transfer?->toAgency?->name,
            'description' => $transfer !== null ? TransferDamages::incidentDescription($transfer) : null,
            'insurer_supplier_id' => $vehicle !== null ? DeclareIncident::insurerOf($vehicle) : null,
        ]);
    }

    public function form(Schema $schema): Schema
    {
        $manages = auth()->user()?->can(Permission::MaintenanceManage->value) ?? false;

        return $schema->components([
            Grid::make(['default' => 1, 'xl' => 3])->columnSpanFull()->schema([
                Grid::make(1)->columnSpan(['default' => 1, 'xl' => 2])->schema([
                    Section::make('1. Véhicule et circonstances')->columns(['default' => 1, 'md' => 3])->schema([
                        Select::make('vehicle_id')->label('Véhicule')->required()->searchable()->columnSpanFull()->live()
                            ->options(fn (): array => Vehicle::query()
                                ->where('status', '!=', VehicleStatus::Retired->value)
                                ->orderBy('plate_number')
                                ->get()
                                ->filter(fn (Vehicle $vehicle): bool => auth()->user()?->can('view', $vehicle) ?? false)
                                ->mapWithKeys(fn (Vehicle $vehicle): array => [$vehicle->id => $vehicle->label()])
                                ->all()),
                        Select::make('contract_id')->label('Contrat (facultatif)')->columnSpanFull()
                            ->helperText('Vide : le contrat en cours du véhicule loué est repris.')
                            ->options(fn (Get $get): array => Contract::query()
                                ->where('vehicle_id', (int) $get('vehicle_id'))
                                ->latest('starts_at')->limit(10)->pluck('number', 'id')->all()),
                        DateTimePicker::make('occurred_at')->label('Date et heure')->required()->seconds(false)->maxDate(now()),
                        TextInput::make('location')->label('Lieu')->maxLength(255)->columnSpan(['default' => 1, 'md' => 2]),
                        Textarea::make('description')->label('Circonstances')->required()->minLength(DeclareIncident::MIN_DESCRIPTION_LENGTH)->rows(3)->columnSpanFull(),
                        Hidden::make('transfer_id'),
                    ]),
                    Section::make('2. Constat et tiers')->columns(['default' => 1, 'md' => 2])->schema([
                        Textarea::make('third_party')->label('Tiers impliqué (facultatif)')->rows(3)
                            ->helperText('Nom, immatriculation, assureur et n° de police du tiers.'),
                        FileUpload::make('report_file')->label('Constat amiable')
                            ->disk(PrivateFiles::DISK)->directory(PrivateFiles::UPLOAD_DIRECTORY)->visibility('private')
                            ->acceptedFileTypes(array_keys(PrivateFiles::TYPES))->maxSize(intdiv(PrivateFiles::MAX_BYTES, 1024))
                            ->previewable(false)->downloadable(false)->openable(false),
                        Select::make('damage_file_id')->label('Dossier de dommage (facultatif)')
                            ->visible(fn (Get $get): bool => filled($get('contract_id')))
                            ->options(fn (Get $get): array => DamageFile::query()->where('contract_id', (int) $get('contract_id'))->pluck('id', 'id')
                                ->mapWithKeys(fn (mixed $id): array => [(int) $id => "Dossier n° {$id}"])->all()),
                    ]),
                    Section::make('3. Assurance et montants')->columns(['default' => 1, 'md' => 3])->schema([
                        Select::make('insurer_supplier_id')->label('Assureur d’Aviator')->searchable()
                            ->options(fn (): array => Supplier::query()->where('is_active', true)->orderBy('name')->pluck('name', 'id')->all()),
                        TextInput::make('report_reference')->label('N° de déclaration')->maxLength(64)
                            ->helperText('Saisi à la réponse de l’assureur.'),
                        AmountField::make('estimated_amount')->label('Montant estimé')->visible($manages)
                            ->helperText('Selon le premier devis.'),
                    ]),
                ]),
                Section::make('Conséquences')->columnSpan(1)->schema([
                    Text::make('Véhicule non loué : il passe « Indisponible » et sort du planning jusqu’à l’expertise. Véhicule loué : son statut change au retour du contrat.'),
                    Text::make('Les réservations touchées sont listées sur la fiche du sinistre, avec un véhicule de remplacement proposé ; rien n’est déplacé d’office.'),
                    Text::make('Les réparations sont suivies par un ordre de réparation lié.'),
                    Text::make('La franchise ou les dégâts facturés au client passent par la facturation ; le coût non couvert, par une dépense « Sinistre non couvert ».'),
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
        $data['estimated_amount'] = AmountInput::parse($data['estimated_amount'] ?? null)?->toDecimalString();

        return MaintenanceScreens::run(fn () => app(DeclareIncident::class)->handle($data, $actor));
    }

    protected function getCreateFormAction(): Action
    {
        return parent::getCreateFormAction()->label('Déclarer le sinistre');
    }

    protected function getRedirectUrl(): string
    {
        return IncidentResource::getUrl('view', ['record' => $this->getRecord()]);
    }

    protected function getCreatedNotificationTitle(): ?string
    {
        return 'Sinistre déclaré. Le montant indemnisé sera saisi à la réponse de l’assureur.';
    }
}
