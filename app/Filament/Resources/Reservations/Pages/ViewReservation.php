<?php

namespace App\Filament\Resources\Reservations\Pages;

use App\Domain\Availability\Actions\AssignVehicle;
use App\Domain\Availability\Actions\CloseReservation;
use App\Domain\Availability\Actions\ReviewOnlineReservation;
use App\Domain\Availability\Actions\SaveReservation;
use App\Domain\Billing\Payments\RecordPayment;
use App\Domain\CustomerPortal\Rentals\ReservationChanges;
use App\Domain\Rental\Actions\OpenContract;
use App\Domain\Rental\Actions\ReviewCustomerRequest;
use App\Enums\CustomerRequestType;
use App\Enums\ReservationStatus;
use App\Filament\Billing\BillingScreens;
use App\Filament\Concerns\DocumentHeading;
use App\Filament\Forms\AmountField;
use App\Filament\Resources\Contracts\ContractResource;
use App\Filament\Resources\Reservations\ReservationResource;
use App\Filament\Resources\Reservations\ReservationScreens;
use App\Models\Contract;
use App\Models\CustomerRequest;
use App\Models\Payment;
use App\Models\PaymentMethod;
use App\Models\Reservation;
use App\Models\User;
use App\Support\Ui\Format;
use Carbon\CarbonImmutable;
use Filament\Actions\Action;
use Filament\Actions\ActionGroup;
use Filament\Forms\Components\DateTimePicker;
use Filament\Forms\Components\Radio;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\ViewRecord;
use Filament\Schemas\Components\Utilities\Set;
use Filament\Support\Icons\Heroicon;
use Illuminate\Contracts\Support\Htmlable;

/**
 * Fiche d'une réservation et ses actions, selon le statut et les droits (RG-13) :
 * modifier les dates (nouveau devis), affecter un véhicule (devis inchangé), annuler
 * avec motif, constater la non-présentation (Q39).
 */
class ViewReservation extends ViewRecord
{
    use DocumentHeading;

    protected static string $resource = ReservationResource::class;

    public function getTitle(): string|Htmlable
    {
        return 'Réservation '.$this->getRecord()->getAttribute('number');
    }

    public function getSubheading(): string|Htmlable|null
    {
        /** @var Reservation $reservation */
        $reservation = $this->getRecord();

        return self::headingLine($reservation->status, [
            $reservation->customer->displayName(),
            $reservation->vehicle?->label() ?? ($reservation->category->name ?? '—').' · véhicule à affecter',
            'départ le '.Format::dateTime($reservation->starts_at),
        ]);
    }

    /** Motifs d'annulation proposés (BO-Resa-Detail) ; « Autre » laisse le texte libre. */
    public const CANCEL_MOTIVES = [
        'customer' => 'Demande du client',
        'vehicle' => 'Véhicule indisponible (sinistre, panne)',
        'duplicate' => 'Réservation en double',
    ];

    protected function getHeaderActions(): array
    {
        $open = fn (Reservation $record): bool => in_array($record->status, ReservationStatus::open(), true)
            && (auth()->user()?->can('update', $record) ?? false);
        // Demande en ligne en attente (D114) : confirmée ou refusée, le client est prévenu.
        $onlineRequest = fn (Reservation $record): bool => $record->status === ReservationStatus::Pending
            && $record->channel === SaveReservation::CHANNEL_ONLINE
            && (auth()->user()?->can('update', $record) ?? false);
        $confirmed = fn (Reservation $record): bool => $record->status === ReservationStatus::Confirmed
            && (auth()->user()?->can('update', $record) ?? false);

        $actions = [
            Action::make('confirmOnline')
                ->label('Confirmer la demande')
                ->icon(Heroicon::OutlinedCheckCircle)
                ->color('success')
                ->visible($onlineRequest)
                ->requiresConfirmation()
                ->modalHeading(fn (Reservation $record): string => 'Confirmer la demande en ligne '.$record->number.' ?')
                ->modalDescription('La disponibilité est contrôlée de nouveau ; le prix annoncé au client est conservé. '
                    .'Une fiche créée en ligne doit d\'abord être complétée (pièce d\'identité ou permis). Le client est prévenu.')
                ->action(fn (Reservation $record) => $this->perform(
                    fn (User $actor) => app(ReviewOnlineReservation::class)->confirm($record, $actor),
                    'Demande confirmée, client prévenu.',
                )),
            Action::make('refuseOnline')
                ->label('Refuser la demande')
                ->icon(Heroicon::OutlinedXCircle)
                ->color('danger')
                ->visible($onlineRequest)
                ->schema([
                    Textarea::make('reason')->label('Motif (obligatoire, non communiqué au client)')->required()
                        ->minLength(CloseReservation::MIN_REASON_LENGTH)->maxLength(255),
                ])
                ->modalHeading(fn (Reservation $record): string => 'Refuser la demande en ligne '.$record->number.' ?')
                ->modalDescription('La période est libérée. Le client lit seulement que l\'agence n\'a pas pu accepter sa demande.')
                ->modalSubmitActionLabel('Refuser la demande')
                ->action(fn (Reservation $record, array $data) => $this->perform(
                    fn (User $actor) => app(ReviewOnlineReservation::class)->refuse($record, (string) $data['reason'], $actor),
                    'Demande refusée, client prévenu.',
                )),
            // Modification ou annulation demandée en ligne après le délai (L-11, D116).
            Action::make('acceptChangeRequest')
                ->label(fn (Reservation $record): string => self::changeRequest($record)?->type === CustomerRequestType::Cancel
                    ? 'Accepter l\'annulation demandée' : 'Accepter la modification demandée')
                ->icon(Heroicon::OutlinedCheckCircle)
                ->visible(fn (Reservation $record): bool => self::changeRequest($record) !== null && (auth()->user()?->can('update', $record) ?? false))
                ->requiresConfirmation()
                ->modalHeading(fn (Reservation $record): string => (self::changeRequest($record)?->type === CustomerRequestType::Cancel ? 'Annuler' : 'Modifier')
                    .' la réservation '.$record->number.' comme demandé en ligne ?')
                ->modalDescription(fn (Reservation $record): string => self::changeSummary($record))
                ->modalSubmitActionLabel('Accepter')
                ->action(function (Reservation $record): void {
                    $request = self::changeRequest($record);

                    if ($request === null) {
                        return;
                    }

                    $this->perform(
                        fn (User $actor) => $request->type === CustomerRequestType::Cancel
                            ? app(ReviewCustomerRequest::class)->acceptCancel($request, $actor)
                            : app(ReviewCustomerRequest::class)->acceptChange($request, $actor),
                        'Demande acceptée, client prévenu.',
                    );
                }),
            Action::make('refuseChangeRequest')
                ->label('Refuser la demande')
                ->icon(Heroicon::OutlinedXCircle)
                ->visible(fn (Reservation $record): bool => self::changeRequest($record) !== null && (auth()->user()?->can('update', $record) ?? false))
                ->schema([
                    Textarea::make('reason')->label('Motif (obligatoire, non communiqué au client)')->required()
                        ->minLength(CloseReservation::MIN_REASON_LENGTH)->maxLength(1000),
                ])
                ->modalHeading('Refuser la demande en ligne ?')
                ->modalDescription('La réservation reste inchangée. Le client lit seulement que l\'agence n\'a pas pu accepter sa demande.')
                ->modalSubmitActionLabel('Refuser')
                ->action(function (Reservation $record, array $data): void {
                    $request = self::changeRequest($record);

                    if ($request === null) {
                        return;
                    }

                    $this->perform(
                        fn (User $actor) => app(ReviewCustomerRequest::class)->refuse($request, (string) $data['reason'], $actor),
                        'Demande refusée, client prévenu.',
                    );
                }),
            // Acompte à la réservation (C-10, D37, Q40) : encaissement rattaché, sans document fiscal.
            Action::make('deposit')
                ->label('Acompte')
                ->icon(Heroicon::OutlinedBanknotes)
                ->color('gray')
                ->visible(fn (Reservation $record): bool => in_array($record->status, [ReservationStatus::Pending, ReservationStatus::Confirmed], true)
                    && (auth()->user()?->can('create', [Payment::class, $record->agency_id]) ?? false))
                ->schema([
                    Select::make('payment_method_id')->label('Mode')->required()
                        ->options(fn (): array => PaymentMethod::query()->where('is_active', true)->orderBy('name')->pluck('name', 'id')->all()),
                    AmountField::make('amount')->label('Montant de l’acompte')->required(),
                    TextInput::make('reference')->label('Référence (chèque, virement, autorisation)')->maxLength(64),
                    TextInput::make('bank_name')->label('Banque (chèque, virement)')->maxLength(120),
                ])
                ->modalDescription('Acompte non imputé, rattaché à la réservation, puis imputé sur la facture du contrat. Aucun document fiscal n’est émis (Q40).')
                ->action(function (Reservation $record, array $data): void {
                    BillingScreens::perform(fn (User $actor) => app(RecordPayment::class)->handle([
                        ...$data, 'agency_id' => $record->agency_id, 'customer_id' => $record->customer_id, 'reservation_id' => $record->id,
                    ], $actor), 'Acompte enregistré.');
                }),
            Action::make('openContract')
                ->label('Créer le contrat')
                ->icon(Heroicon::OutlinedDocumentText)
                ->color('primary')
                ->visible($confirmed)
                ->schema(fn (Reservation $record): array => $record->vehicle_id !== null ? [] : [
                    Select::make('vehicle_id')->label('Véhicule disponible')->required()
                        ->options(fn (): array => ReservationScreens::vehicleOptions(
                            $record->agency_id,
                            $record->vehicle_category_id,
                            $record->starts_at->timezone((string) config('app.timezone'))->format('Y-m-d H:i'),
                            $record->ends_at->timezone((string) config('app.timezone'))->format('Y-m-d H:i'),
                        )),
                ])
                ->requiresConfirmation(fn (Reservation $record): bool => $record->vehicle_id !== null)
                ->modalDescription('Devis, options et remise sont repris tels quels ; la réservation devient « convertie ».')
                ->action(function (Reservation $record, array $data): void {
                    /** @var User $actor */
                    $actor = auth()->user();

                    /** @var Contract $contract */
                    $contract = ReservationScreens::run(fn () => app(OpenContract::class)->fromReservation(
                        $record,
                        is_numeric($data['vehicle_id'] ?? null) ? (int) $data['vehicle_id'] : null,
                        $actor,
                    ));

                    Notification::make()->success()->title("Contrat {$contract->number} créé.")->send();
                    $this->redirect(ContractResource::getUrl('view', ['record' => $contract]));
                }),
            Action::make('confirm')
                ->label('Confirmer')
                ->icon(Heroicon::OutlinedCheckCircle)
                ->color('success')
                ->visible(fn (Reservation $record): bool => $record->status === ReservationStatus::Draft
                    && (auth()->user()?->can('update', $record) ?? false))
                ->requiresConfirmation()
                ->modalDescription('La disponibilité est contrôlée de nouveau et le devis recalculé. Un client sur liste noire exige la dérogation approuvée du super admin.')
                ->action(fn (Reservation $record) => $this->perform(
                    fn (User $actor) => app(SaveReservation::class)->handle($record, ['status' => ReservationStatus::Confirmed->value], $actor),
                    'Réservation confirmée.',
                )),
            Action::make('reschedule')
                ->label('Modifier les dates')
                ->icon(Heroicon::OutlinedCalendarDays)
                ->visible($open)
                ->fillForm(fn (Reservation $record): array => [
                    'starts_at' => $record->starts_at->timezone((string) config('app.timezone'))->format('Y-m-d H:i'),
                    'ends_at' => $record->ends_at->timezone((string) config('app.timezone'))->format('Y-m-d H:i'),
                ])
                ->schema([
                    DateTimePicker::make('starts_at')->label('Départ')->seconds(false)->required(),
                    DateTimePicker::make('ends_at')->label('Retour')->seconds(false)->required()->after('starts_at'),
                ])
                ->modalDescription('Le devis est recalculé ; le véhicule affecté est conservé s\'il reste libre.')
                ->action(fn (Reservation $record, array $data) => $this->perform(
                    fn (User $actor) => app(SaveReservation::class)->handle($record, ['starts_at' => $data['starts_at'], 'ends_at' => $data['ends_at']], $actor),
                    'Dates modifiées.',
                )),
            Action::make('assignVehicle')
                ->label('Affecter un véhicule')
                ->icon(Heroicon::OutlinedTruck)
                ->visible($confirmed)
                ->schema(fn (Reservation $record): array => [
                    Select::make('vehicle_id')->label('Véhicule disponible')->required()
                        ->options(fn (): array => ReservationScreens::vehicleOptions(
                            $record->agency_id,
                            $record->vehicle_category_id,
                            $record->starts_at->timezone((string) config('app.timezone'))->format('Y-m-d H:i'),
                            $record->ends_at->timezone((string) config('app.timezone'))->format('Y-m-d H:i'),
                        )),
                ])
                ->action(fn (Reservation $record, array $data) => $this->perform(
                    fn (User $actor) => app(AssignVehicle::class)->handle($record, (int) $data['vehicle_id'], $actor),
                    'Véhicule affecté.',
                )),
            Action::make('cancel')
                ->label('Annuler')
                ->icon(Heroicon::OutlinedXCircle)
                ->color('danger')
                ->visible(fn (Reservation $record): bool => $open($record) && ! $onlineRequest($record))
                // BO-Resa-Detail (C13) : motifs en cartes qui pré-remplissent le texte, envoyé tel quel
                // à l'action existante ; le texte reste obligatoire et modifiable.
                ->schema([
                    Radio::make('motive')->label('Motif')->live()
                        ->options(self::CANCEL_MOTIVES + ['other' => 'Autre motif (à préciser)'])
                        ->extraAttributes(['class' => 'av-radio-cards'])
                        ->afterStateUpdated(fn (?string $state, Set $set) => $set('reason', self::CANCEL_MOTIVES[$state] ?? '')),
                    Textarea::make('reason')->label('Motif (obligatoire)')->required()->minLength(CloseReservation::MIN_REASON_LENGTH)->maxLength(255),
                ])
                ->modalHeading(fn (Reservation $record): string => 'Annuler la réservation '.$record->number.' ?')
                ->modalDescription(fn (Reservation $record): string => ($record->vehicle !== null
                    ? 'Le véhicule '.$record->vehicle->label().' redeviendra disponible du '.Format::date($record->starts_at).' au '.Format::date($record->ends_at).'. '
                    : 'La période est libérée. ').'L\'annulation est tracée et ne peut pas être défaite ; la réservation est conservée.')
                ->modalSubmitActionLabel('Annuler la réservation')
                ->modalCancelActionLabel('Garder la réservation')
                ->action(fn (Reservation $record, array $data) => $this->perform(
                    fn (User $actor) => app(CloseReservation::class)->cancel($record, (string) $data['reason'], $actor),
                    'Réservation annulée.',
                )),
            Action::make('noShow')
                ->label('Client non présenté')
                ->icon(Heroicon::OutlinedUserMinus)
                ->color('warning')
                ->visible($confirmed)
                ->requiresConfirmation()
                ->action(fn (Reservation $record) => $this->perform(
                    fn (User $actor) => app(CloseReservation::class)->markNoShow($record, $actor),
                    'Non-présentation enregistrée.',
                )),
        ];

        // Présentation de BO-Resa-Detail : une seule action principale (le contrat), l'annulation
        // en danger-soft, le reste en secondaire. Logique et visibilité inchangées.
        foreach ($actions as $action) {
            match ($action->getName()) {
                'openContract' => $action->label('Convertir en contrat →')->color('primary'),
                'cancel' => $action->label('Annuler la réservation')->color('danger')->outlined(),
                'refuseOnline' => $action->color('danger')->outlined(),
                'confirmOnline' => $action->color('primary'),
                'acceptChangeRequest' => $action->color('primary'),
                'refuseChangeRequest' => $action->color('danger')->outlined(),
                default => $action->color('gray'),
            };
        }

        // Au premier niveau : annuler, modifier, confirmer, convertir (maquette) ; le reste
        // (acompte, affectation, non-présentation) dans « Plus d'actions ».
        $order = ['refuseChangeRequest', 'acceptChangeRequest', 'cancel', 'refuseOnline', 'reschedule', 'confirm', 'confirmOnline', 'openContract'];
        $top = [];
        $more = [];

        foreach ($actions as $action) {
            $position = array_search($action->getName(), $order, true);

            if ($position === false) {
                $more[] = $action;
            } else {
                $top[$position] = $action;
            }
        }

        ksort($top);
        $top = array_values($top);

        return [ActionGroup::make($more)->label('Plus d’actions')->icon(Heroicon::OutlinedEllipsisHorizontal)->button()->color('gray'), ...$top];
    }

    /** Demande de modification ou d'annulation ouverte (L-11), pour une réservation à venir. */
    private static function changeRequest(Reservation $record): ?CustomerRequest
    {
        return in_array($record->status, [ReservationStatus::Pending, ReservationStatus::Confirmed], true)
            ? ReservationChanges::openRequest($record)
            : null;
    }

    private static function changeSummary(Reservation $record): string
    {
        $request = self::changeRequest($record);

        if ($request?->type === CustomerRequestType::Cancel) {
            return 'La période est libérée ; motif « '.ReviewCustomerRequest::CANCEL_REASON.' ». Le client est prévenu.';
        }

        $startsAt = $request?->payload['new_starts_at'] ?? null;
        $endsAt = $request?->payload['new_ends_at'] ?? null;
        $total = $request?->payload['indicative_total'] ?? null;

        return 'Nouvelles dates : du '.Format::dateTime(is_string($startsAt) ? CarbonImmutable::parse($startsAt) : null)
            .' au '.Format::dateTime(is_string($endsAt) ? CarbonImmutable::parse($endsAt) : null)
            .(is_string($total) ? ' ; prix indicatif annoncé au client : '.Format::money($total).' HT' : '')
            .'. Disponibilité contrôlée de nouveau, devis recalculé ; une remise accordée est gardée. Le client est prévenu.';
    }

    /**
     * @param  callable(User): mixed  $write
     */
    private function perform(callable $write, string $success): void
    {
        /** @var User $actor */
        $actor = auth()->user();

        ReservationScreens::run(fn () => $write($actor));

        Notification::make()->success()->title($success)->send();
        $this->record->refresh();
    }
}
