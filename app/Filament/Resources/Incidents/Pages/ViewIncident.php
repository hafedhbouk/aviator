<?php

declare(strict_types=1);

namespace App\Filament\Resources\Incidents\Pages;

use App\Domain\Maintenance\Actions\DeclareIncident;
use App\Domain\Maintenance\Actions\OpenIncidentRepair;
use App\Domain\Maintenance\Actions\PlanMaintenanceOrder;
use App\Domain\Maintenance\Actions\RecordIncidentStep;
use App\Domain\Maintenance\Actions\SettleIncident;
use App\Domain\Maintenance\Actions\UpdateIncident;
use App\Domain\Maintenance\AffectedReservations;
use App\Domain\Maintenance\IncidentBalance;
use App\Domain\Maintenance\IncidentPieces;
use App\Domain\Maintenance\IncidentProgress;
use App\Domain\Maintenance\IncidentReminders;
use App\Domain\Rental\PhotoComparison;
use App\Enums\IncidentStatus;
use App\Enums\IncidentStepKind;
use App\Enums\VehicleStatus;
use App\Filament\Concerns\DocumentHeading;
use App\Filament\Forms\AmountField;
use App\Filament\Resources\Contracts\ContractResource;
use App\Filament\Resources\Incidents\IncidentResource;
use App\Filament\Resources\MaintenanceOrders\MaintenanceOrderResource;
use App\Filament\Resources\MaintenanceOrders\MaintenanceScreens;
use App\Filament\Resources\MaintenanceOrders\ReassignsReservations;
use App\Models\Contract;
use App\Models\DamageFileDocument;
use App\Models\Incident;
use App\Models\IncidentStep;
use App\Models\MaintenanceOrder;
use App\Models\Reservation;
use App\Models\Supplier;
use App\Models\User;
use App\Models\VehicleStatusLog;
use App\Settings\FleetSettings;
use App\Support\Files\PrivateFiles;
use App\Support\Money\AmountInput;
use App\Support\Money\Money;
use App\Support\Ui\Format;
use App\Support\Ui\Progress;
use App\Support\Ui\VehicleIllustration;
use Carbon\CarbonImmutable;
use Filament\Actions\Action;
use Filament\Forms\Components\DatePicker;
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
 *
 * Avenant « Évolutions du parc », lot E5 : réparations rattachées (ordre ouvert d'ici), journal
 * daté des étapes (D142), bilan (IncidentBalance), relance de l'assureur (Q139) et
 * sinistralité du véhicule sur 24 mois.
 *
 * Complément, lot C3 : pièces du dossier cochées au fil des étapes (IncidentPieces) et photos
 * du départ et du retour du contrat jointes d'office ; un lien n'apparaît que si l'utilisateur
 * peut ouvrir le fichier (policy du sinistre, de la réparation ou du contrat).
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
     * Frise d'étapes du sinistre (complément « Évolutions du parc », lot C1), lue par IncidentProgress.
     */
    public function progress(): Progress
    {
        return app(IncidentProgress::class)->for($this->incident());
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

    public function balance(): IncidentBalance
    {
        return IncidentBalance::for($this->incident());
    }

    /**
     * Journal daté (D142), du plus ancien au plus récent.
     *
     * @return list<array{kind: string, date: string, author: string, note: string|null, url: string|null}>
     */
    public function steps(): array
    {
        return IncidentStep::query()->where('incident_id', $this->incident()->id)
            ->with('author')->orderBy('occurred_on')->orderBy('id')->get()
            ->map(fn (IncidentStep $step): array => [
                'kind' => $step->kind->label(),
                'date' => Format::date($step->occurred_on),
                'author' => $step->author->name ?? '—',
                'note' => $step->note,
                'url' => $step->file_path === null ? null : route('filament.admin.private-files.incident-step', ['step' => $step->id]),
            ])->all();
    }

    /**
     * Relance de l'assureur (Q139) : date de la dernière nouvelle et date de relance, tant que
     * l'indemnité n'est pas reçue ; null si la relance est coupée ou sans objet.
     *
     * @return array{since: string, due: string, late: bool}|null
     */
    public function reminder(): ?array
    {
        $incident = $this->incident();
        $days = app(FleetSettings::class)->incident_reminder_days;

        if ($days <= 0 || ! in_array($incident->status, [IncidentStatus::Open, IncidentStatus::Assessed], true)) {
            return null;
        }

        $timezone = (string) config('app.timezone');
        $since = IncidentReminders::lastInsurerNews($incident->loadMissing('steps'), $timezone);
        $due = $since->addDays($days);

        return ['since' => Format::date($since), 'due' => Format::date($due), 'late' => ! $due->greaterThan(CarbonImmutable::today($timezone))];
    }

    /**
     * Sinistralité du véhicule (lot E5) : sinistres des 24 derniers mois, celui-ci compris.
     * Seulement ceux que l'utilisateur peut ouvrir (IncidentPolicy, RG-13) : un véhicule passé
     * par une autre agence n'en montre pas les sinistres à l'agent (lot E9).
     *
     * @return list<array{number: string, date: string, status: IncidentStatus, url: string, current: bool}>
     */
    public function vehicleIncidents(): array
    {
        $incident = $this->incident();
        $user = auth()->user();

        return Incident::query()->withoutGlobalScopes()
            ->where('vehicle_id', $incident->vehicle_id)
            ->where('occurred_at', '>=', CarbonImmutable::now()->subMonths(24))
            ->orderByDesc('occurred_at')->get()
            ->filter(fn (Incident $other): bool => $user instanceof User && $user->can('view', $other))
            ->values()
            ->map(fn (Incident $other): array => [
                'number' => $other->number,
                'date' => Format::date($other->occurred_at),
                'status' => $other->status,
                'url' => IncidentResource::getUrl('view', ['record' => $other]),
                'current' => $other->id === $incident->id,
            ])->all();
    }

    /**
     * Pièces du dossier (lot C3), avec les liens que l'utilisateur peut ouvrir.
     *
     * @return list<array{label: string, state: string, note: string, links: list<array{label: string, url: string|null}>}>
     */
    public function pieces(): array
    {
        return array_map(fn (array $piece): array => [
            'label' => $piece['label'],
            'state' => $piece['state'],
            'note' => $piece['note'],
            'links' => array_map(fn (array $source): array => ['label' => $source['label'], 'url' => $this->sourceUrl($source['type'], $source['id'])], $piece['sources']),
        ], app(IncidentPieces::class)->for($this->incident()));
    }

    /**
     * Photos du contrat jointes d'office (lot C3) : première photo du départ et du retour par
     * angle, seulement si l'utilisateur voit le contrat (photos servies sous sa policy).
     *
     * @return array{compare: string, pdf: string, rows: list<array{angle: string, departure: string|null, return: string|null}>}|null
     */
    public function contractPhotos(): ?array
    {
        $contract = $this->visibleContract();

        if ($contract === null) {
            return null;
        }

        $url = fn (array $photos): ?string => $photos === [] ? null : route('filament.admin.private-files.inspection-photo', ['photo' => $photos[0]->id]);
        $rows = array_map(fn (array $row): array => ['angle' => $row['angle'], 'departure' => $url($row['departure']), 'return' => $url($row['return'])],
            app(PhotoComparison::class)->for($contract));

        return $rows === [] ? null : [
            'compare' => ContractResource::getUrl('photos', ['record' => $contract]),
            'pdf' => route('filament.admin.documents.photo-file', ['contract' => $contract->id]),
            'rows' => $rows,
        ];
    }

    private function visibleContract(): ?Contract
    {
        $incident = $this->incident();
        $contract = $incident->contract_id === null ? null : Contract::query()->find($incident->contract_id);

        return $contract !== null && (auth()->user()?->can('view', $contract) ?? false) ? $contract : null;
    }

    private function sourceUrl(string $type, int $id): ?string
    {
        $user = auth()->user();

        return match ($type) {
            'incident-report' => $this->reportUrl(),
            'incident-step' => route('filament.admin.private-files.incident-step', ['step' => $id]),
            'maintenance-order' => ($order = MaintenanceOrder::query()->withoutGlobalScopes()->find($id)) !== null && $user?->can('view', $order)
                ? route('filament.admin.private-files.maintenance-order', ['order' => $id]) : null,
            // Même contrôle que DamageFileDocumentController : contrat du dossier de dommage, avec la portée.
            'damage-document' => ($document = DamageFileDocument::query()->with('file')->find($id)) !== null
                && ($contract = Contract::query()->find($document->file->contract_id)) !== null && $user?->can('view', $contract)
                ? route('filament.admin.private-files.damage-document', ['document' => $id]) : null,
            'contract-photos' => $this->visibleContract() !== null ? ContractResource::getUrl('photos', ['record' => $id]) : null,
            default => null,
        };
    }

    public function orderUrl(MaintenanceOrder $order): string
    {
        return MaintenanceOrderResource::getUrl('view', ['record' => $order]);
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
            Action::make('recordStep')->label('Noter une étape')->color('gray')
                ->visible(fn (Incident $record): bool => $record->status !== IncidentStatus::Closed && ($actor()->can('update', $record) || $actor()->can('settle', $record)))
                ->fillForm(fn (): array => ['occurred_on' => CarbonImmutable::today((string) config('app.timezone'))->toDateString()])
                ->schema([
                    Select::make('kind')->label('Étape')->required()
                        ->options(collect(IncidentStepKind::cases())->mapWithKeys(fn (IncidentStepKind $kind): array => [$kind->value => $kind->label()])->all()),
                    DatePicker::make('occurred_on')->label('Date')->required()->maxDate(now()),
                    Textarea::make('note')->label('Précision')->maxLength(RecordIncidentStep::MAX_NOTE_LENGTH)->rows(2),
                    FileUpload::make('file')->label('Pièce (devis, rapport d’expertise, courrier…)')
                        ->disk(PrivateFiles::DISK)->directory(PrivateFiles::UPLOAD_DIRECTORY)->visibility('private')
                        ->acceptedFileTypes(array_keys(PrivateFiles::TYPES))->maxSize(intdiv(PrivateFiles::MAX_BYTES, 1024))
                        ->previewable(false)->downloadable(false)->openable(false),
                ])
                ->action(function (Incident $record, array $data) use ($actor): void {
                    MaintenanceScreens::run(fn () => app(RecordIncidentStep::class)->handle($record, $data, $actor()));
                    Notification::make()->success()->title('Étape notée au journal.')->send();
                }),
            Action::make('openRepair')->label('Ouvrir une réparation')->color('gray')
                ->visible(fn (Incident $record): bool => $record->status !== IncidentStatus::Closed && $actor()->can('create', MaintenanceOrder::class) && $actor()->can('view', $record))
                ->modalDescription('Ordre de réparation rattaché au sinistre : le véhicule est retiré du planning sur la période. Le devis ou la facture du garage se saisit ensuite sur l’ordre.')
                ->fillForm(function (): array {
                    $start = CarbonImmutable::now()->timezone((string) config('app.timezone'))->startOfHour()->addHour();

                    return ['planned_start_at' => $start->toDateTimeString(), 'planned_end_at' => $start->addDays(2)->toDateTimeString(), 'description' => 'Réparation du sinistre '.$this->incident()->number];
                })
                ->schema([
                    Select::make('supplier_id')->label('Garage')->searchable()
                        ->options(fn (): array => Supplier::query()->where('is_active', true)->orderBy('name')->pluck('name', 'id')->all()),
                    DateTimePicker::make('planned_start_at')->label('Début')->required()->seconds(false),
                    DateTimePicker::make('planned_end_at')->label('Fin prévue')->required()->seconds(false)->after('planned_start_at'),
                    Textarea::make('description')->label('Travaux')->required()->minLength(PlanMaintenanceOrder::MIN_DESCRIPTION_LENGTH)->rows(3),
                ])
                ->action(function (Incident $record, array $data) use ($actor): void {
                    $order = MaintenanceScreens::run(fn () => app(OpenIncidentRepair::class)->handle($record, $data, $actor())->order);
                    Notification::make()->success()->title('Réparation '.$order->number.' ouverte : le véhicule est retiré du planning sur la période.')->send();
                }),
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
