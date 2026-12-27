<?php

declare(strict_types=1);

namespace App\Filament\Resources\Transfers\Pages;

use App\Domain\Maintenance\AffectedReservations;
use App\Domain\Transfers\Actions\CancelTransfer;
use App\Domain\Transfers\Actions\DepartTransfer;
use App\Domain\Transfers\Actions\ReceiveTransfer;
use App\Domain\Transfers\Actions\RecordTransferDamage;
use App\Domain\Transfers\Actions\SignTransfer;
use App\Domain\Transfers\Exceptions\TransferException;
use App\Domain\Transfers\TransferCosts;
use App\Domain\Transfers\TransferDamages;
use App\Domain\Transfers\TransferProgress;
use App\Domain\Transfers\TransferRouteDiagram;
use App\Domain\Transfers\TransferSignatures;
use App\Enums\DamageSeverity;
use App\Enums\ExpenseStatus;
use App\Enums\TransferDriverKind;
use App\Enums\TransferStatus;
use App\Enums\VehicleZone;
use App\Filament\Concerns\DocumentHeading;
use App\Filament\Resources\ApprovalRequests\ApprovalRequestResource;
use App\Filament\Resources\Expenses\ExpenseForm;
use App\Filament\Resources\Incidents\IncidentResource;
use App\Filament\Resources\MaintenanceOrders\MaintenanceScreens;
use App\Filament\Resources\Transfers\TransferResource;
use App\Filament\Resources\Vehicles\VehicleResource;
use App\Models\Expense;
use App\Models\Incident;
use App\Models\Reservation;
use App\Models\Transfer;
use App\Models\TransferDamage;
use App\Models\TransferPhoto;
use App\Models\TransferSignature;
use App\Models\User;
use App\Settings\FleetSettings;
use App\Settings\InspectionSettings;
use App\Support\Authorization\Permission;
use App\Support\Files\PrivateFiles;
use App\Support\Ui\Format;
use App\Support\Ui\Progress;
use Carbon\CarbonImmutable;
use Filament\Actions\Action;
use Filament\Forms\Components\DateTimePicker;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\ViewRecord;
use Illuminate\Contracts\Support\Htmlable;
use Illuminate\Validation\ValidationException;
use InvalidArgumentException;

/**
 * Fiche d'un transfert (lot E7) : trajet demandé, accord, départ, arrivée, écart de
 * kilométrage, photos ; réservations du véhicule à réaffecter tant qu'il n'est pas reçu.
 * Actions selon TransferPolicy : remettre au convoyeur (agence de départ), recevoir (agence
 * d'arrivée), annuler (demandeur ou siège). L'accord se donne dans « Approbations ».
 */
class ViewTransfer extends ViewRecord
{
    use DocumentHeading;

    protected static string $resource = TransferResource::class;

    protected string $view = 'filament.transfers.view-transfer';

    /** @var array<string, string> Nom du convoyeur saisi par case « stage_role » (C5c, Q151). */
    public array $signerNames = [];

    /** @var array<string, string> Motif d'absence saisi par case « stage_role » (C5c, Q152). */
    public array $missingReasons = [];

    /** @var array<string, array{zone: string, description: string, severity: string}> Dommage en saisie, par étape (C5d). */
    public array $damageForms = [
        TransferDamage::DEPARTURE => ['zone' => '', 'description' => '', 'severity' => 'minor'],
        TransferDamage::ARRIVAL => ['zone' => '', 'description' => '', 'severity' => 'minor'],
    ];

    protected function fillForm(): void {}

    /**
     * Dommages du trajet (lot C5d, Q153, Q154) : état de départ (repris du dernier état des lieux,
     * confirmé ou complété) et nouveaux dommages à l'arrivée. Aucun avant le départ.
     *
     * @return array{
     *     stages: list<array{stage: string, title: string, editable: bool, confirmed: bool, rows: list<array{id: int, zone: string, description: string, severity: string, carried: bool, removable: bool}>}>,
     *     new_count: int,
     *     zones: array<string, string>,
     *     severities: array<string, string>,
     *     incidents: list<array{number: string, url: string}>
     * }|null
     */
    public function damages(): ?array
    {
        $transfer = $this->transfer();

        if (! in_array($transfer->status, [TransferStatus::InTransit, TransferStatus::Received], true)) {
            return null;
        }

        $user = auth()->user();
        $recorded = $transfer->damages()->get()->groupBy('stage');
        $stages = [];

        foreach ([TransferDamage::DEPARTURE => 'Au départ', TransferDamage::ARRIVAL => 'Nouveaux à l’arrivée'] as $stage => $title) {
            $editable = $user instanceof User && TransferDamages::canRecord($user, $transfer, $stage);
            $stages[] = [
                'stage' => $stage,
                'title' => $title,
                'editable' => $editable,
                'confirmed' => $stage === TransferDamage::DEPARTURE && TransferDamages::departureConfirmed($transfer),
                'rows' => array_values(($recorded->get($stage) ?? collect())->map(fn (TransferDamage $damage): array => [
                    'id' => $damage->id,
                    'zone' => $damage->zone->label(),
                    'description' => $damage->description,
                    'severity' => $damage->severity->label(),
                    'carried' => ! $damage->is_new,
                    'removable' => $editable && $damage->is_new,
                ])->all()),
            ];
        }

        return [
            'stages' => $stages,
            'new_count' => count($stages[1]['rows']),
            'zones' => collect(VehicleZone::cases())->mapWithKeys(fn (VehicleZone $zone): array => [$zone->value => $zone->label()])->all(),
            'severities' => collect(DamageSeverity::cases())->mapWithKeys(fn (DamageSeverity $severity): array => [$severity->value => $severity->label()])->all(),
            // C6 : seulement les sinistres que l'utilisateur peut ouvrir (l'agence de départ ne voit
            // pas le numéro d'un sinistre de l'agence d'arrivée, comme la sinistralité en E9).
            'incidents' => array_values($transfer->incidents()->get()
                ->filter(fn (Incident $incident): bool => $user?->can('view', $incident) ?? false)
                ->map(fn (Incident $incident): array => ['number' => $incident->number, 'url' => IncidentResource::getUrl('view', ['record' => $incident])])
                ->all()),
        ];
    }

    public function addTransferDamage(string $stage): void
    {
        $this->attemptOnRecord(function (User $actor) use ($stage): void {
            app(RecordTransferDamage::class)->add($this->transfer(), $stage, $this->damageForms[$stage] ?? [], $actor);
            $this->damageForms[$stage] = ['zone' => '', 'description' => '', 'severity' => 'minor'];
        }, 'Dommage noté.');
    }

    public function removeTransferDamage(int $damageId): void
    {
        $damage = TransferDamage::query()->where('transfer_id', $this->transfer()->id)->findOrFail($damageId);
        $this->attemptOnRecord(fn (User $actor) => app(RecordTransferDamage::class)->remove($damage, $actor), 'Dommage retiré.');
    }

    /**
     * Cases de signature (lot C5c) : signée (image), motivée, ou à faire ; modifiables pendant le
     * trajet par l'agence de l'étape (TransferSignatures::canRecord). Aucune avant le départ.
     *
     * Clé « stage_role » : un point serait lu par Livewire comme un tableau imbriqué.
     *
     * @return list<array{slot: string, stage: string, role: string, label: string, signer: string|null, url: string|null, reason: string|null, editable: bool, driver: bool}>
     */
    public function signatureSlots(): array
    {
        $transfer = $this->transfer();

        if (! in_array($transfer->status, [TransferStatus::InTransit, TransferStatus::Received], true)) {
            return [];
        }

        $user = auth()->user();
        $recorded = $transfer->signatures()->get()->keyBy(fn (TransferSignature $signature): string => $signature->stage.'.'.$signature->role);
        $slots = [];

        foreach (TransferSignatures::slots($transfer) as $slot) {
            [$stage, $role] = explode('.', $slot);
            $signature = $recorded->get($slot);
            $slots[] = [
                'slot' => "{$stage}_{$role}",
                'stage' => $stage,
                'role' => $role,
                'label' => ucfirst(TransferSignatures::LABELS[$slot]),
                'signer' => $signature?->signer_name,
                'url' => $signature?->path === null ? null
                    : route('filament.admin.private-files.transfer-signature', ['signature' => $signature->id]).'?v='.substr((string) $signature->sha256, 0, 8),
                'reason' => $signature?->missing_reason,
                'editable' => $user instanceof User && TransferSignatures::canRecord($user, $transfer, $stage),
                'driver' => $role === TransferSignature::DRIVER,
            ];
            $this->signerNames["{$stage}_{$role}"] ??= (string) ($role === TransferSignature::DRIVER ? $transfer->driver_name : '');
        }

        return $slots;
    }

    public function saveTransferSignature(string $stage, string $role, string $dataUrl): void
    {
        $this->attemptOnRecord(fn (User $actor) => app(SignTransfer::class)->sign($this->transfer(), $stage, $role, $dataUrl, $actor, $this->signerNames["{$stage}_{$role}"] ?? null), 'Signature enregistrée.');
    }

    public function markSignatureMissing(string $stage, string $role): void
    {
        $this->attemptOnRecord(fn (User $actor) => app(SignTransfer::class)->markMissing($this->transfer(), $stage, $role, (string) ($this->missingReasons["{$stage}_{$role}"] ?? ''), $actor), 'Absence de signature notée.');
    }

    /**
     * Action de la fiche (signature, dommage) : erreur du domaine en notification.
     *
     * @param  callable(User): mixed  $action
     */
    private function attemptOnRecord(callable $action, string $success): void
    {
        $actor = auth()->user();
        abort_unless($actor instanceof User, 403);

        try {
            $action($actor);
        } catch (TransferException|InvalidArgumentException $exception) {
            Notification::make()->danger()->title($exception->getMessage())->send();

            return;
        } catch (ValidationException $exception) {
            Notification::make()->danger()->title((string) collect($exception->errors())->flatten()->first())->send();

            return;
        }

        Notification::make()->success()->title($success)->send();
    }

    public function transfer(): Transfer
    {
        /** @var Transfer $transfer */
        $transfer = $this->getRecord();

        return $transfer->loadMissing(['vehicle', 'fromAgency', 'toAgency', 'requester', 'photos']);
    }

    /**
     * Frise d'étapes du transfert (complément « Évolutions du parc », lot C1), lue par TransferProgress.
     */
    public function progress(): Progress
    {
        return app(TransferProgress::class)->for($this->transfer());
    }

    /**
     * @return array<string, string>
     */
    public function getBreadcrumbs(): array
    {
        return [VehicleResource::getUrl() => 'Parc', TransferResource::getUrl() => 'Transferts', $this->transfer()->number];
    }

    public function getTitle(): string|Htmlable
    {
        return 'Transfert '.$this->transfer()->number;
    }

    public function getSubheading(): string|Htmlable|null
    {
        $transfer = $this->transfer();

        return self::headingLine($transfer->status, [
            ($transfer->fromAgency->name ?? '—').' → '.($transfer->toAgency->name ?? '—'),
            'souhaité pour le '.Format::date($transfer->needed_on),
        ]);
    }

    public function approvalUrl(): ?string
    {
        $transfer = $this->transfer();

        $approval = $transfer->approvalRequest;

        return $approval !== null && (auth()->user()?->can('view', $approval) ?? false)
            ? ApprovalRequestResource::getUrl('view', ['record' => $transfer->approval_request_id])
            : null;
    }

    /**
     * Schéma du trajet (lot C5b) : agences placées par TransferRouteDiagram (TODO(Q159)),
     * trait du départ à l'arrivée, distance prévue au milieu du trait.
     *
     * @return array{
     *     agencies: list<array{id: int, name: string, x: int, y: int, role: 'from'|'to'|'other', placed: 'manual'|'city'|'none'}>,
     *     route: array{x1: int, y1: int, x2: int, y2: int}|null,
     *     unplaced: bool,
     *     distance: array{x: int, y: int, label: string}|null,
     *     summary: string
     * }
     */
    public function routeDiagram(): array
    {
        $transfer = $this->transfer();
        $diagram = app(TransferRouteDiagram::class)->for($transfer);
        $route = $diagram['route'];

        return $diagram + [
            'distance' => $route === null ? null : [
                'x' => intdiv($route['x1'] + $route['x2'], 2),
                'y' => intdiv($route['y1'] + $route['y2'], 2),
                'label' => Format::km($transfer->distance_km),
            ],
            'summary' => 'De '.($transfer->fromAgency->name ?? '—').' vers '.($transfer->toAgency->name ?? '—')
                .' · '.Format::km($transfer->distance_km).' prévus',
        ];
    }

    /**
     * Frais du trajet (lot C5e), pour le siège seulement (dépenses, D70) : null pour un autre profil.
     *
     * @return array{rows: list<array{nature: string, date: string, supplier: string, excl_tax: string, incl_tax: string, cancelled: ExpenseStatus|null}>, total_excl_tax: string, total_incl_tax: string, agency: string}|null
     */
    public function costs(): ?array
    {
        $user = auth()->user();

        if (! $user instanceof User || ! $user->can('viewAny', Expense::class)) {
            return null;
        }

        $transfer = $this->transfer();
        $costs = app(TransferCosts::class)->for($transfer);

        return [
            'rows' => array_map(fn (Expense $expense): array => [
                'nature' => $expense->nature->label(),
                'date' => Format::date($expense->spent_on),
                'supplier' => $expense->supplier->name ?? ($expense->description ?? '—'),
                'excl_tax' => Format::money($expense->amount_excl_tax),
                'incl_tax' => Format::money($expense->amount_incl_tax),
                'cancelled' => $expense->status === ExpenseStatus::Cancelled ? $expense->status : null,
            ], $costs['expenses']),
            'total_excl_tax' => Format::money($costs['total_excl_tax']),
            'total_incl_tax' => Format::money($costs['total_incl_tax']),
            'agency' => (TransferCosts::chargedAgencyId($transfer) === $transfer->from_agency_id ? $transfer->fromAgency : $transfer->toAgency)->name ?? '—',
        ];
    }

    /**
     * Écart de kilométrage relevé (Q138) : signalé au-delà de la tolérance réglée.
     *
     * @return array{text: string, flagged: bool}|null
     */
    public function gap(): ?array
    {
        $transfer = $this->transfer();

        if ($transfer->mileage_gap_km === null || $transfer->arrival_mileage === null || $transfer->departure_mileage === null) {
            return null;
        }

        $tolerance = app(FleetSettings::class)->transfer_mileage_tolerance_km;
        $driven = $transfer->arrival_mileage - $transfer->departure_mileage;
        $gap = $transfer->mileage_gap_km;

        return [
            'text' => Format::km($driven).' parcourus pour '.Format::km($transfer->distance_km).' prévus : écart de '.($gap > 0 ? '+' : '').number_format($gap, 0, ',', "\u{202F}").' km (tolérance '.Format::km($tolerance).')',
            'flagged' => abs($gap) > $tolerance,
        ];
    }

    /**
     * @return array{departure: list<array{url: string}>, arrival: list<array{url: string}>}
     */
    public function photos(): array
    {
        $photos = ['departure' => [], 'arrival' => []];

        foreach ($this->transfer()->photos as $photo) {
            $photos[$photo->stage === TransferPhoto::ARRIVAL ? 'arrival' : 'departure'][] = [
                'url' => route('filament.admin.private-files.transfer-photo', ['photo' => $photo->id]),
            ];
        }

        return $photos;
    }

    /**
     * Réservations confirmées du véhicule à réaffecter : il quitte l'agence de départ.
     *
     * @return list<Reservation>
     */
    public function affectedReservations(): array
    {
        $transfer = $this->transfer();

        if (! in_array($transfer->status, [TransferStatus::Requested, TransferStatus::Approved, TransferStatus::InTransit], true)) {
            return [];
        }

        return array_values(array_filter(
            array_column(app(AffectedReservations::class)->fromNow($transfer->vehicle_id), 'reservation'),
            fn (Reservation $reservation): bool => $reservation->agency_id === $transfer->from_agency_id,
        ));
    }

    public function fuel(?int $eighths): string
    {
        return $eighths === null ? '—' : $eighths.'/8';
    }

    protected function getHeaderActions(): array
    {
        $actor = fn (): User => auth()->user() ?? abort(403);
        $photos = fn (string $name): FileUpload => FileUpload::make($name)->label('Photos du véhicule')->multiple()->image()
            ->maxFiles(app(InspectionSettings::class)->max_photos)
            ->disk(PrivateFiles::DISK)->directory(PrivateFiles::UPLOAD_DIRECTORY)->visibility('private')
            ->maxSize(8 * 1024)->previewable(false)->downloadable(false)->openable(false);

        return [
            Action::make('depart')->label('Remettre au convoyeur')
                ->visible(fn (Transfer $record): bool => $actor()->can('depart', $record))
                ->modalDescription('Le véhicule quitte le planning de l’agence jusqu’à l’arrivée prévue. Une réservation sur cette période doit d’abord être réaffectée.')
                ->fillForm(fn (Transfer $record): array => [
                    'mileage' => $record->vehicle->mileage,
                    'fuel_eighths' => 8,
                    'driver_kind' => TransferDriverKind::Employee->value,
                    'planned_arrival_at' => CarbonImmutable::now()->timezone((string) config('app.timezone'))->addHours(4)->startOfHour()->toDateTimeString(),
                ])
                ->schema([
                    TextInput::make('mileage')->label('Kilométrage au départ')->required()->integer()->minValue(0),
                    Select::make('fuel_eighths')->label('Carburant')->required()
                        ->options(collect(range(0, 8))->mapWithKeys(fn (int $e): array => [$e => $e.'/8'])->all()),
                    Select::make('driver_kind')->label('Convoyeur')->required()
                        ->options(collect(TransferDriverKind::cases())->mapWithKeys(fn (TransferDriverKind $kind): array => [$kind->value => $kind->label()])->all()),
                    TextInput::make('driver_name')->label('Nom du convoyeur')->required()->maxLength(120),
                    DateTimePicker::make('planned_arrival_at')->label('Arrivée prévue')->required()->seconds(false),
                    $photos('photos'),
                ])
                ->action(function (Transfer $record, array $data) use ($actor): void {
                    MaintenanceScreens::run(fn () => app(DepartTransfer::class)->handle($record, $data, $actor()));
                    Notification::make()->success()->title('Véhicule parti : « Transfert » dans le planning jusqu’à son arrivée.')->send();
                }),
            Action::make('receive')->label('Réceptionner le véhicule')
                ->visible(fn (Transfer $record): bool => $actor()->can('receive', $record))
                ->fillForm(fn (Transfer $record): array => ['mileage' => ($record->departure_mileage ?? 0) + $record->distance_km, 'fuel_eighths' => $record->departure_fuel_eighths])
                ->schema([
                    TextInput::make('mileage')->label('Kilométrage à l’arrivée')->required()->integer()->minValue(0),
                    Select::make('fuel_eighths')->label('Carburant')->required()
                        ->options(collect(range(0, 8))->mapWithKeys(fn (int $e): array => [$e => $e.'/8'])->all()),
                    $photos('photos'),
                ])
                ->action(function (Transfer $record, array $data) use ($actor): void {
                    MaintenanceScreens::run(fn () => app(ReceiveTransfer::class)->handle($record, $data, $actor()));
                    Notification::make()->success()->title('Véhicule reçu : il est maintenant dans votre agence.')->send();
                }),
            // Lot C5e : frais du trajet, dépense rattachée au transfert (siège, expenses.manage).
            Action::make('recordCost')->label('Ajouter un frais')->color('gray')
                ->visible(fn (Transfer $record): bool => $actor()->can('create', Expense::class) && TransferCosts::acceptsCosts($record))
                ->modalHeading('Frais du trajet')
                ->fillForm(fn (): array => ['spent_on' => CarbonImmutable::today()->toDateString(), 'charge_month' => CarbonImmutable::today()->startOfMonth()->toDateString()])
                ->schema(ExpenseForm::components(fromTransfer: true))->modalWidth('3xl')
                ->action(function (Transfer $record, array $data): void {
                    ExpenseForm::record($data, transfer: $record);
                    Notification::make()->success()->title('Frais enregistré : il compte dans les dépenses du véhicule.')->send();
                }),
            // Lot C5d, TODO(Q154) : le siège déclare un sinistre depuis le transfert reçu, s'il a de nouveaux dommages.
            Action::make('declareIncident')->label('Déclarer un sinistre')->color('gray')
                ->visible(fn (Transfer $record): bool => (bool) config('aviator.transfers.damages.incident_from_transfer')
                    && $record->status === TransferStatus::Received
                    && TransferDamages::newOnArrival($record) > 0
                    && $actor()->can(Permission::FleetManage->value)
                    && $actor()->can('create', Incident::class))
                ->url(fn (Transfer $record): string => IncidentResource::getUrl('create').'?transfer='.$record->id),
            Action::make('cancel')->label('Annuler le transfert')->color('gray')
                ->visible(fn (Transfer $record): bool => $actor()->can('cancel', $record))
                ->schema([Textarea::make('reason')->label('Motif')->required()->minLength(CancelTransfer::MIN_REASON_LENGTH)->rows(2)])
                ->action(function (Transfer $record, array $data) use ($actor): void {
                    MaintenanceScreens::run(fn () => app(CancelTransfer::class)->handle($record, (string) $data['reason'], $actor()));
                    Notification::make()->success()->title('Transfert annulé.')->send();
                }),
        ];
    }
}
