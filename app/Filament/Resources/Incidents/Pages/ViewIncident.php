<?php

declare(strict_types=1);

namespace App\Filament\Resources\Incidents\Pages;

use App\Domain\Maintenance\Actions\DeclareIncident;
use App\Domain\Maintenance\Actions\SettleIncident;
use App\Domain\Maintenance\Actions\UpdateIncident;
use App\Domain\Maintenance\AffectedReservations;
use App\Enums\IncidentStatus;
use App\Enums\VehicleStatus;
use App\Filament\Concerns\DocumentHeading;
use App\Filament\Forms\AmountField;
use App\Filament\Resources\Incidents\IncidentResource;
use App\Filament\Resources\MaintenanceOrders\MaintenanceOrderResource;
use App\Filament\Resources\MaintenanceOrders\MaintenanceScreens;
use App\Filament\Resources\MaintenanceOrders\ReassignsReservations;
use App\Models\Incident;
use App\Models\Reservation;
use App\Models\Supplier;
use App\Models\User;
use App\Models\VehicleStatusLog;
use App\Support\Files\PrivateFiles;
use App\Support\Money\AmountInput;
use App\Support\Money\Money;
use App\Support\Ui\Format;
use App\Support\Ui\VehicleIllustration;
use Filament\Actions\Action;
use Filament\Forms\Components\DateTimePicker;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\ViewRecord;
use Illuminate\Contracts\Support\Htmlable;

/**
 * Fiche d'un sinistre (G-06) : véhicule, circonstances, assurance et montants (part non
 * couverte = estimé − indemnisé, I-21), effet sur les réservations (D69), suivi. Actions
 * selon la policy (D70) : compléter (agence, sinistre ouvert), expertise, indemnisation,
 * clôture (siège). Aucune facturation ici (D76).
 */
class ViewIncident extends ViewRecord
{
    use DocumentHeading;
    use ReassignsReservations;

    protected static string $resource = IncidentResource::class;

    protected string $view = 'filament.maintenance.view-incident';

    /**
     * Pas de formulaire générique : les montants (Money) ne passent pas par Livewire.
     */
    protected function fillForm(): void {}

    public function incident(): Incident
    {
        /** @var Incident $incident */
        $incident = $this->getRecord();

        return $incident->loadMissing(['vehicle.category', 'vehicle.agency', 'vehicle.currentAgency', 'contract', 'insurer', 'agency']);
    }

    /**
     * @return array<string, string>
     */
    public function getBreadcrumbs(): array
    {
        return [MaintenanceOrderResource::getUrl() => 'Maintenance et sinistres', $this->incident()->number];
    }

    public function getTitle(): string|Htmlable
    {
        return 'Sinistre '.$this->incident()->number;
    }

    public function getSubheading(): string|Htmlable|null
    {
        $incident = $this->incident();

        return self::headingLine($incident->status, [
            'Survenu le '.Format::dateTime($incident->occurred_at).($incident->location !== null ? ' · '.$incident->location : ''),
            'agence de '.($incident->agency->name ?? '—'),
        ]);
    }

    /**
     * @return array{kind: string, color: string, alt: string}
     */
    public function vehicleImage(): array
    {
        return VehicleIllustration::for($this->incident()->vehicle);
    }

    /**
     * Part non couverte (I-21) : estimé − indemnisé, une fois l'indemnité connue.
     */
    public function uncovered(): ?Money
    {
        $incident = $this->incident();

        return $incident->estimated_amount !== null && $incident->indemnified_amount !== null
            ? $incident->estimated_amount->minus($incident->indemnified_amount)
            : null;
    }

    public function immobilises(): bool
    {
        $incident = $this->incident();

        return $incident->status === IncidentStatus::Open && $incident->vehicle->status === VehicleStatus::Unavailable;
    }

    /**
     * @return list<array{reservation: Reservation, candidates: list<array{vehicle_id: int, label: string}>}>
     */
    public function affectedReservations(): array
    {
        return $this->immobilises() ? app(AffectedReservations::class)->fromNow($this->incident()->vehicle_id) : [];
    }

    public function reportUrl(): ?string
    {
        $incident = $this->incident();

        return $incident->report_file_path === null ? null : route('filament.admin.private-files.incident-report', ['incident' => $incident->id]);
    }

    /**
     * @return list<array{title: string, meta: string, state: string}>
     */
    public function history(): array
    {
        $incident = $this->incident();
        $items = [['title' => 'Sinistre déclaré', 'meta' => Format::dateTime($incident->created_at), 'state' => 'done']];

        foreach (VehicleStatusLog::query()->where('cause_type', $incident->getMorphClass())->where('cause_id', $incident->id)->orderBy('occurred_at')->get() as $log) {
            $items[] = ['title' => 'Véhicule passé « '.$log->to_status->label().' »', 'meta' => Format::dateTime($log->occurred_at), 'state' => 'done'];
        }

        $items[] = match ($incident->status) {
            IncidentStatus::Open => ['title' => 'Expertise attendue', 'meta' => 'Montant estimé à saisir par le siège', 'state' => 'current'],
            IncidentStatus::Assessed => ['title' => 'Expertisé', 'meta' => 'Estimé '.Format::money($incident->estimated_amount).' · indemnité attendue', 'state' => 'current'],
            IncidentStatus::Indemnified => ['title' => 'Indemnisé', 'meta' => Format::money($incident->indemnified_amount), 'state' => 'current'],
            IncidentStatus::Closed => ['title' => 'Sinistre clos', 'meta' => Format::dateTime($incident->closed_at), 'state' => 'done'],
        };

        return $items;
    }

    protected function getHeaderActions(): array
    {
        $actor = fn (): User => auth()->user() ?? abort(403);

        return [
            Action::make('edit')->label('Compléter')->color('gray')
                ->visible(fn (Incident $record): bool => $actor()->can('update', $record))
                ->fillForm(fn (Incident $record): array => [
                    'occurred_at' => $record->occurred_at->timezone((string) config('app.timezone'))->toDateTimeString(),
                    'location' => $record->location, 'description' => $record->description, 'third_party' => $record->third_party,
                    'insurer_supplier_id' => $record->insurer_supplier_id, 'report_reference' => $record->report_reference,
                ])
                ->schema([
                    DateTimePicker::make('occurred_at')->label('Date et heure')->required()->seconds(false)->maxDate(now()),
                    TextInput::make('location')->label('Lieu')->maxLength(255),
                    Textarea::make('description')->label('Circonstances')->required()->minLength(DeclareIncident::MIN_DESCRIPTION_LENGTH)->rows(3),
                    Textarea::make('third_party')->label('Tiers impliqué')->rows(2),
                    Select::make('insurer_supplier_id')->label('Assureur d’Aviator')->searchable()
                        ->options(fn (): array => Supplier::query()->where('is_active', true)->orderBy('name')->pluck('name', 'id')->all()),
                    TextInput::make('report_reference')->label('N° de déclaration')->maxLength(64),
                    FileUpload::make('report_file')->label('Constat amiable')
                        ->disk(PrivateFiles::DISK)->directory(PrivateFiles::UPLOAD_DIRECTORY)->visibility('private')
                        ->acceptedFileTypes(array_keys(PrivateFiles::TYPES))->maxSize(intdiv(PrivateFiles::MAX_BYTES, 1024))
                        ->previewable(false)->downloadable(false)->openable(false),
                ])
                ->action(function (Incident $record, array $data) use ($actor): void {
                    MaintenanceScreens::run(fn () => app(UpdateIncident::class)->handle($record, $data, $actor()));
                    Notification::make()->success()->title('Sinistre complété.')->send();
                }),
            Action::make('assess')->label('Enregistrer l’expertise')
                ->visible(fn (Incident $record): bool => $record->status === IncidentStatus::Open && $actor()->can('settle', $record))
                ->modalDescription('Le véhicule sort de l’indisponibilité due au sinistre. Une réparation se suit par un ordre de réparation.')
                ->fillForm(fn (Incident $record): array => ['estimated_amount' => $record->estimated_amount?->toDecimalString(), 'report_reference' => $record->report_reference])
                ->schema([
                    AmountField::make('estimated_amount')->label('Montant estimé')->required(),
                    TextInput::make('report_reference')->label('N° de déclaration')->maxLength(64),
                ])
                ->action(function (Incident $record, array $data) use ($actor): void {
                    $data['estimated_amount'] = AmountInput::parse($data['estimated_amount'] ?? null)?->toDecimalString();
                    MaintenanceScreens::run(fn () => app(SettleIncident::class)->assess($record, $data, $actor()));
                    Notification::make()->success()->title('Expertise enregistrée.')->send();
                }),
            Action::make('indemnify')->label('Saisir l’indemnisation')
                ->visible(fn (Incident $record): bool => $record->status === IncidentStatus::Assessed && $actor()->can('settle', $record))
                ->schema([
                    AmountField::make('indemnified_amount')->label('Montant indemnisé par l’assureur')->required(),
                ])
                ->action(function (Incident $record, array $data) use ($actor): void {
                    $data['indemnified_amount'] = AmountInput::parse($data['indemnified_amount'] ?? null)?->toDecimalString();
                    MaintenanceScreens::run(fn () => app(SettleIncident::class)->indemnify($record, $data, $actor()));
                    Notification::make()->success()->title('Indemnisation enregistrée.')->send();
                }),
            Action::make('close')->label('Clore le sinistre')->color('gray')
                ->visible(fn (Incident $record): bool => $actor()->can('settle', $record))
                ->requiresConfirmation()
                ->modalDescription('Le sinistre ne pourra plus être modifié. Un véhicule encore indisponible pour ce sinistre redevient disponible.')
                ->action(function (Incident $record) use ($actor): void {
                    MaintenanceScreens::run(fn () => app(SettleIncident::class)->close($record, $actor()));
                    Notification::make()->success()->title('Sinistre clos.')->send();
                }),
        ];
    }
}
