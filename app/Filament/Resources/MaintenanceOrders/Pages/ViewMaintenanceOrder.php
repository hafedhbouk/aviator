<?php

declare(strict_types=1);

namespace App\Filament\Resources\MaintenanceOrders\Pages;

use App\Domain\Availability\Actions\AssignVehicle;
use App\Domain\Maintenance\Actions\CancelMaintenanceOrder;
use App\Domain\Maintenance\Actions\CompleteMaintenanceOrder;
use App\Domain\Maintenance\Actions\PlanMaintenanceOrder;
use App\Domain\Maintenance\Actions\RescheduleMaintenanceOrder;
use App\Domain\Maintenance\Actions\SetMaintenanceAmount;
use App\Domain\Maintenance\Actions\StartMaintenanceOrder;
use App\Domain\Maintenance\AffectedReservations;
use App\Enums\MaintenanceAmountKind;
use App\Enums\MaintenanceOrderStatus;
use App\Enums\MaintenanceType;
use App\Filament\Concerns\DocumentHeading;
use App\Filament\Forms\AmountField;
use App\Filament\Resources\MaintenanceOrders\MaintenanceOrderResource;
use App\Filament\Resources\MaintenanceOrders\MaintenanceScreens;
use App\Models\MaintenanceOrder;
use App\Models\PaymentMethod;
use App\Models\Reservation;
use App\Models\Supplier;
use App\Models\User;
use App\Models\VehicleStatusLog;
use App\Support\Files\PrivateFiles;
use App\Support\Money\AmountInput;
use App\Support\Ui\Format;
use App\Support\Ui\VehicleIllustration;
use Carbon\CarbonImmutable;
use Filament\Actions\Action;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\DateTimePicker;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\Radio;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\ViewRecord;
use Filament\Schemas\Components\Utilities\Get;
use Illuminate\Contracts\Support\Htmlable;

/**
 * Fiche d'une intervention (BO-Intervention) : véhicule, intervention (G-02), montant et
 * justificatif (RG-17), effet sur les réservations avec la réaffectation proposée (G-03,
 * D69), suivi. Actions selon la policy (D70) : démarrer, modifier, saisir le montant,
 * terminer (dépense, D67), annuler. Aucune règle ici : tout passe par le domaine.
 */
class ViewMaintenanceOrder extends ViewRecord
{
    use DocumentHeading;

    protected static string $resource = MaintenanceOrderResource::class;

    protected string $view = 'filament.maintenance.view-order';

    /**
     * Pas de formulaire générique : les montants (Money) ne passent pas par Livewire.
     */
    protected function fillForm(): void {}

    public function order(): MaintenanceOrder
    {
        /** @var MaintenanceOrder $order */
        $order = $this->getRecord();

        return $order->loadMissing(['vehicle.category', 'supplier', 'agency', 'contract', 'plan', 'expense']);
    }

    /**
     * @return array<string, string>
     */
    public function getBreadcrumbs(): array
    {
        return [MaintenanceOrderResource::getUrl() => 'Maintenance et sinistres', $this->order()->number];
    }

    public function getTitle(): string|Htmlable
    {
        $order = $this->order();

        return ($order->type === MaintenanceType::Repair ? 'Ordre de réparation ' : $order->type->label().' ').$order->number;
    }

    public function getSubheading(): string|Htmlable|null
    {
        $order = $this->order();

        return self::headingLine($order->status, [
            'Créé le '.Format::dateTime($order->created_at).($order->contract !== null ? ' depuis la restitution du contrat '.$order->contract->number : ''),
            'agence de '.($order->agency->name ?? '—'),
        ]);
    }

    /**
     * @return array{kind: string, color: string, alt: string}
     */
    public function vehicleImage(): array
    {
        return VehicleIllustration::for($this->order()->vehicle);
    }

    /**
     * @return list<array{reservation: Reservation, candidates: list<array{vehicle_id: int, label: string}>}>
     */
    public function affectedReservations(): array
    {
        return app(AffectedReservations::class)->for($this->order());
    }

    public function fileUrl(): ?string
    {
        $order = $this->order();

        return $order->file_path === null ? null : route('filament.admin.private-files.maintenance-order', ['order' => $order->id]);
    }

    /**
     * Suivi (x-av.timeline) : création, changements de statut du véhicule dus à l'ordre, fin
     * ou annulation.
     *
     * @return list<array{title: string, meta: string, state: string}>
     */
    public function history(): array
    {
        $order = $this->order();
        $items = [['title' => 'Intervention créée', 'meta' => Format::dateTime($order->created_at), 'state' => 'done']];

        foreach (VehicleStatusLog::query()->where('cause_type', $order->getMorphClass())->where('cause_id', $order->id)->orderBy('occurred_at')->get() as $log) {
            $items[] = ['title' => 'Véhicule passé « '.$log->to_status->label().' »', 'meta' => Format::dateTime($log->occurred_at), 'state' => 'done'];
        }

        if ($order->status === MaintenanceOrderStatus::Done) {
            $items[] = ['title' => 'Intervention terminée', 'meta' => Format::dateTime($order->ended_at).($order->expense !== null ? ' · dépense de '.Format::money($order->expense->amount_excl_tax).' HT' : ' · sans coût'), 'state' => 'done'];
        } elseif ($order->status === MaintenanceOrderStatus::Cancelled) {
            $items[] = ['title' => 'Intervention annulée', 'meta' => Format::dateTime($order->cancelled_at).' · '.$order->cancellation_reason, 'state' => 'done'];
        } else {
            $items[] = ['title' => 'Fin prévue', 'meta' => Format::dateTime($order->planned_end_at), 'state' => 'current'];
        }

        return $items;
    }

    /**
     * Réaffectation d'une réservation touchée (D69), par AssignVehicle et ses contrôles.
     */
    public function reassign(int $reservationId, int $vehicleId): void
    {
        $reservation = Reservation::query()->find($reservationId);
        $actor = auth()->user();

        if ($reservation === null || ! $actor instanceof User) {
            return;
        }

        MaintenanceScreens::run(fn () => app(AssignVehicle::class)->handle($reservation, $vehicleId, $actor));
        Notification::make()->success()->title("Réservation {$reservation->number} réaffectée.")->send();
    }

    protected function getHeaderActions(): array
    {
        $actor = fn (): User => auth()->user() ?? abort(403);

        return [
            Action::make('start')->label('Démarrer l\'intervention')
                ->visible(fn (MaintenanceOrder $record): bool => $actor()->can('start', $record))
                ->requiresConfirmation()
                ->modalDescription('Le véhicule passe « En maintenance » et ne peut plus être réservé (G-03).')
                ->action(function (MaintenanceOrder $record) use ($actor): void {
                    MaintenanceScreens::run(fn () => app(StartMaintenanceOrder::class)->handle($record, $actor()));
                    Notification::make()->success()->title('Intervention démarrée : véhicule en maintenance.')->send();
                }),
            Action::make('edit')->label('Modifier')->color('gray')
                ->visible(fn (MaintenanceOrder $record): bool => $actor()->can('update', $record))
                ->fillForm(fn (MaintenanceOrder $record): array => [
                    'type' => $record->type->value, 'supplier_id' => $record->supplier_id, 'description' => $record->description,
                    'planned_start_at' => $record->planned_start_at->timezone((string) config('app.timezone'))->toDateTimeString(),
                    'planned_end_at' => $record->planned_end_at->timezone((string) config('app.timezone'))->toDateTimeString(),
                ])
                ->schema(fn (MaintenanceOrder $record): array => [
                    Select::make('type')->label('Type')->required()
                        ->options(collect(MaintenanceType::cases())->mapWithKeys(fn (MaintenanceType $type): array => [$type->value => $type->label()])->all()),
                    Select::make('supplier_id')->label('Fournisseur')->searchable()
                        ->options(fn (): array => Supplier::query()->where('is_active', true)->orderBy('name')->pluck('name', 'id')->all()),
                    DateTimePicker::make('planned_start_at')->label('Début')->seconds(false)->required()
                        ->disabled($record->status === MaintenanceOrderStatus::InProgress),
                    DateTimePicker::make('planned_end_at')->label('Fin prévue')->seconds(false)->required(),
                    Textarea::make('reason')->label('Motif de la prolongation')
                        ->visible($record->status === MaintenanceOrderStatus::InProgress)
                        ->helperText('Obligatoire si la fin prévue change pendant l\'intervention.'),
                    Textarea::make('description')->label('Description')->required()->minLength(PlanMaintenanceOrder::MIN_DESCRIPTION_LENGTH)->rows(3),
                ])
                ->action(function (MaintenanceOrder $record, array $data) use ($actor): void {
                    MaintenanceScreens::run(fn () => app(RescheduleMaintenanceOrder::class)->handle($record, $data, $actor(), $data['reason'] ?? null));
                    Notification::make()->success()->title('Intervention modifiée.')->send();
                }),
            Action::make('amount')->label('Montant et justificatif')->color('gray')
                ->visible(fn (MaintenanceOrder $record): bool => $actor()->can('setAmount', $record))
                ->fillForm(fn (MaintenanceOrder $record): array => [
                    'amount_kind' => ($record->amount_kind ?? MaintenanceAmountKind::Quote)->value,
                    'amount' => $record->amount?->toDecimalString(),
                    'charge_month' => ($record->charge_month ?? CarbonImmutable::now())->toDateString(),
                ])
                ->schema([
                    Radio::make('amount_kind')->label('Montant')->inline()->required()
                        ->options(collect(MaintenanceAmountKind::cases())->mapWithKeys(fn (MaintenanceAmountKind $kind): array => [$kind->value => $kind->label()])->all()),
                    AmountField::make('amount')->label('Montant HT')->required(),
                    DatePicker::make('charge_month')->label('Mois d\'imputation (RG-17)')->required()
                        ->helperText('La dépense n\'est comptée qu\'une fois, dans ce mois.'),
                    self::fileField()->label('Devis ou facture du fournisseur'),
                ])
                ->action(function (MaintenanceOrder $record, array $data) use ($actor): void {
                    $data['amount'] = AmountInput::parse($data['amount'] ?? null)?->toDecimalString();
                    MaintenanceScreens::run(fn () => app(SetMaintenanceAmount::class)->handle($record, $data, $actor()));
                    Notification::make()->success()->title('Montant enregistré.')->send();
                }),
            Action::make('cancel')->label('Annuler')->color('danger')->outlined()
                ->visible(fn (MaintenanceOrder $record): bool => $actor()->can('cancel', $record))
                ->schema([
                    Textarea::make('reason')->label('Motif de l\'annulation')->required()->minLength(CancelMaintenanceOrder::MIN_REASON_LENGTH),
                ])
                ->action(function (MaintenanceOrder $record, array $data) use ($actor): void {
                    MaintenanceScreens::run(fn () => app(CancelMaintenanceOrder::class)->handle($record, (string) $data['reason'], $actor()));
                    Notification::make()->success()->title('Intervention annulée.')->send();
                }),
            Action::make('complete')->label('Terminer l\'intervention')
                ->visible(fn (MaintenanceOrder $record): bool => $actor()->can('complete', $record))
                ->modalDescription('Le véhicule redevient « Disponible » ; la facture devient une dépense du mois d\'imputation (RG-17).')
                ->fillForm(fn (MaintenanceOrder $record): array => [
                    'without_cost' => false,
                    'amount_excl_tax' => $record->amount_kind === MaintenanceAmountKind::Invoice ? $record->amount?->toDecimalString() : null,
                    'spent_on' => CarbonImmutable::now()->toDateString(),
                    'charge_month' => ($record->charge_month ?? CarbonImmutable::now())->toDateString(),
                    'ended_mileage' => $record->vehicle->mileage,
                ])
                ->schema(fn (MaintenanceOrder $record): array => [
                    Toggle::make('without_cost')->label('Intervention sans coût (garantie, contrôle gratuit)')->live(),
                    TextInput::make('document_number')->label('N° de la facture du fournisseur')->maxLength(64)
                        ->hidden(fn (Get $get): bool => (bool) $get('without_cost')),
                    AmountField::make('amount_excl_tax')->label('Montant HT')->required(fn (Get $get): bool => ! $get('without_cost'))
                        ->hidden(fn (Get $get): bool => (bool) $get('without_cost')),
                    TextInput::make('tax_rate')->label('Taux de TVA de la facture (%)')->numeric()->minValue(0)->maxValue(100)
                        ->required(fn (Get $get): bool => ! $get('without_cost'))->hidden(fn (Get $get): bool => (bool) $get('without_cost'))
                        ->helperText('Recopié de la facture du fournisseur.'),
                    AmountField::make('tax_amount')->label('TVA de la facture (facultatif)')
                        ->helperText('Vide : HT × taux, arrondi au millime.')->hidden(fn (Get $get): bool => (bool) $get('without_cost')),
                    DatePicker::make('spent_on')->label('Date de la facture')->required(fn (Get $get): bool => ! $get('without_cost'))
                        ->hidden(fn (Get $get): bool => (bool) $get('without_cost')),
                    DatePicker::make('charge_month')->label('Mois d\'imputation (RG-17)')->required(fn (Get $get): bool => ! $get('without_cost'))
                        ->hidden(fn (Get $get): bool => (bool) $get('without_cost')),
                    Select::make('payment_method_id')->label('Mode de paiement')
                        ->options(fn (): array => PaymentMethod::query()->where('is_active', true)->orderBy('name')->pluck('name', 'id')->all())
                        ->hidden(fn (Get $get): bool => (bool) $get('without_cost')),
                    self::fileField()->label($record->file_path === null ? 'Facture du fournisseur (obligatoire)' : 'Facture du fournisseur (remplace le justificatif)')
                        ->hidden(fn (Get $get): bool => (bool) $get('without_cost')),
                    TextInput::make('ended_mileage')->label('Kilométrage en fin d\'intervention')->integer()->minValue(0),
                ])
                ->action(function (MaintenanceOrder $record, array $data) use ($actor): void {
                    foreach (['amount_excl_tax', 'tax_amount'] as $field) {
                        $data[$field] = AmountInput::parse($data[$field] ?? null)?->toDecimalString();
                    }

                    MaintenanceScreens::run(fn () => app(CompleteMaintenanceOrder::class)->handle($record, $data, $actor()));
                    Notification::make()->success()->title('Intervention terminée : véhicule disponible.')->send();
                }),
        ];
    }

    private static function fileField(): FileUpload
    {
        return FileUpload::make('file')
            ->disk(PrivateFiles::DISK)
            ->directory(PrivateFiles::UPLOAD_DIRECTORY)
            ->visibility('private')
            ->acceptedFileTypes(array_keys(PrivateFiles::TYPES))
            ->maxSize(intdiv(PrivateFiles::MAX_BYTES, 1024))
            ->previewable(false)
            ->downloadable(false)
            ->openable(false);
    }
}
