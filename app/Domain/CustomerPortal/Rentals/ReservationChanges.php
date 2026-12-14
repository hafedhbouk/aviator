<?php

declare(strict_types=1);

namespace App\Domain\CustomerPortal\Rentals;

use App\Domain\Availability\Actions\CloseReservation;
use App\Domain\Availability\Actions\SaveReservation;
use App\Domain\Availability\Exceptions\InvalidPeriod;
use App\Domain\Availability\Exceptions\ReservationException;
use App\Domain\Availability\Period;
use App\Domain\Availability\ReservationRules;
use App\Domain\Crm\Exceptions\CustomerBlocked;
use App\Domain\CustomerPortal\Booking\OnlineBooking;
use App\Domain\CustomerPortal\Booking\SearchCriteria;
use App\Domain\CustomerPortal\CustomerPortal;
use App\Domain\Fleet\Exceptions\VehicleNotRentable;
use App\Domain\Notifications\CustomerRequestAlert;
use App\Domain\Pricing\Exceptions\QuoteUnavailable;
use App\Domain\Pricing\PriceQuote;
use App\Domain\Pricing\QuoteCalculator;
use App\Enums\CustomerRequestStatus;
use App\Enums\CustomerRequestType;
use App\Enums\ReservationStatus;
use App\Models\CustomerAccount;
use App\Models\CustomerRequest;
use App\Models\Option;
use App\Models\Reservation;
use App\Notifications\Client\ReservationUpdateNotification;
use App\Settings\OnlineSettings;
use App\Support\Money\Money;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Modification et annulation d'une réservation depuis l'espace client (L-11, D116, lot L9).
 *
 * - Réservation « En attente » ou « Confirmée » de la fiche du compte (CustomerPortal::owned,
 *   RG-19), adressée par son ULID.
 * - Délai : jusqu'à `online.change_deadline_hours` heures avant le départ, à la minute près
 *   (départ − délai compris). Dans le délai, modification (dates, options ; même agence et
 *   même catégorie) et annulation directes par les actions du comptoir
 *   (SaveReservation::changeOnline, CloseReservation::cancelOnline) ; l'agence est prévenue.
 * - Au-delà du délai, ou pour une réservation remisée par l'agence (le prix remisé ne se
 *   recalcule pas en ligne), la modification ou l'annulation devient une demande à
 *   l'agence (`customer_requests`, type change ou cancel), une seule ouverte par
 *   réservation ; décision par ReviewCustomerRequest.
 * - Prix : recalculé par le service de tarification du comptoir (RG-18) à l'aperçu et de
 *   nouveau à l'enregistrement ; disponibilité contrôlée sous verrou à l'enregistrement.
 * - Options : celles proposées en ligne se cochent ; les autres options de la réservation
 *   (posées au comptoir) sont gardées telles quelles.
 */
final class ReservationChanges
{
    public const FIELD_START = 'depart';

    public const FIELD_END = 'retour';

    public const FIELD_OPTIONS = 'options';

    private const UPCOMING = [ReservationStatus::Pending, ReservationStatus::Confirmed];

    public function __construct(
        private readonly CustomerPortal $portal,
        private readonly OnlineBooking $booking,
        private readonly ReservationRules $rules,
        private readonly QuoteCalculator $quotes,
        private readonly OnlineSettings $settings,
        private readonly CustomerRequestAlert $alert,
    ) {}

    /** Échéance des changements en ligne : départ − délai réglé. */
    public function deadline(Reservation $reservation): CarbonImmutable
    {
        return $reservation->starts_at->subHours($this->settings->change_deadline_hours);
    }

    /** Dans le délai : jusqu'à l'échéance comprise. */
    public function inDeadline(Reservation $reservation, ?CarbonImmutable $now = null): bool
    {
        return ($now ?? CarbonImmutable::now())->lessThanOrEqualTo($this->deadline($reservation));
    }

    /** Modification enregistrée tout de suite (sinon : demande à l'agence). */
    public function direct(Reservation $reservation, ?CarbonImmutable $now = null): bool
    {
        return $this->inDeadline($reservation, $now) && ! $reservation->discount_amount->isPositive();
    }

    /** Annulation enregistrée tout de suite (dans le délai) ; sinon demande à l'agence. */
    public function cancelsDirectly(string $publicId): bool
    {
        $reservation = $this->upcoming($publicId);

        return $reservation !== null && $this->inDeadline($reservation);
    }

    /**
     * Formulaire de modification ; `$input` : dates et options proposées (aperçu du prix).
     * Null si la réservation n'est pas une réservation à venir du compte (404).
     *
     * @param  array<string, mixed>|null  $input
     */
    public function form(string $publicId, ?array $input = null): ?ChangeForm
    {
        $reservation = $this->upcoming($publicId);

        if ($reservation === null) {
            return null;
        }

        $offered = $this->booking->offeredOptions();
        $current = $reservation->options()->pluck('quantity', 'option_id')->map(fn (mixed $q): int => (int) $q)->all();
        $codes = $input === null ? null : $this->codes($input);
        $selected = $offered->filter(fn (Option $option): bool => $codes === null
            ? array_key_exists($option->id, $current)
            : in_array(mb_strtoupper($option->code), $codes, true));

        $preview = null;
        $values = [
            self::FIELD_START => $reservation->starts_at->timezone((string) config('app.timezone'))->format(SearchCriteria::DATE_FORMAT),
            self::FIELD_END => $reservation->ends_at->timezone((string) config('app.timezone'))->format(SearchCriteria::DATE_FORMAT),
        ];

        if ($input !== null) {
            $values = [
                self::FIELD_START => is_string($input[self::FIELD_START] ?? null) ? $input[self::FIELD_START] : '',
                self::FIELD_END => is_string($input[self::FIELD_END] ?? null) ? $input[self::FIELD_END] : '',
            ];
            $preview = $this->quote($reservation, $this->period($input), $this->options($reservation, $input));
        }

        $open = self::openRequest($reservation);

        return new ChangeForm(
            publicId: $reservation->ulid,
            number: $reservation->number,
            category: $reservation->category->name ?? 'Véhicule',
            startsAt: $reservation->starts_at,
            endsAt: $reservation->ends_at,
            currentTotal: $reservation->estimated_total_amount,
            deadline: $this->deadline($reservation),
            direct: $this->direct($reservation),
            pendingRequest: $open?->type,
            options: $offered->map(fn (Option $option): array => [
                'code' => $option->code,
                'label' => $option->name,
                'per_day' => $option->pricing_unit === 'per_day',
                'unit_amount' => $option->amount ?? Money::zero(),
                'selected' => $selected->contains('id', $option->id),
            ])->values()->all(),
            values: $values,
            preview: $preview,
        );
    }

    /**
     * @param  array<string, mixed>  $input
     *
     * @throws ValidationException dates refusées, catégorie complète, demande déjà ouverte
     */
    public function change(CustomerAccount $account, string $publicId, array $input): ChangeOutcome
    {
        $reservation = $this->upcomingOrFail($publicId);
        $period = $this->period($input);
        $options = $this->options($reservation, $input);
        $quote = $this->quote($reservation, $period, $options);

        if (! $this->direct($reservation)) {
            $this->request($account, $reservation, CustomerRequestType::Change, [
                'previous_starts_at' => $reservation->starts_at->toIso8601String(),
                'previous_ends_at' => $reservation->ends_at->toIso8601String(),
                'new_starts_at' => $period->startsAt->toIso8601String(),
                'new_ends_at' => $period->endsAt->toIso8601String(),
                'options' => $options,
                'indicative_total' => $quote->totalExcludingTax->toDecimalString(),
            ]);

            return ChangeOutcome::Requested;
        }

        try {
            $changed = app(SaveReservation::class)->changeOnline($reservation, $period, $options);
        } catch (CustomerBlocked) {
            // D115 : même réponse pour toute cause, sans motif.
            throw ValidationException::withMessages([self::FIELD_START => 'Modification impossible en ligne : contactez l\'agence.']);
        } catch (ReservationException|VehicleNotRentable $exception) {
            throw ValidationException::withMessages([self::FIELD_START => $this->message($exception)]);
        }

        $account->notify(new ReservationUpdateNotification(ReservationUpdateNotification::CHANGED, $changed->number));
        $this->alert->reservationChanged($changed);

        return ChangeOutcome::Applied;
    }

    /**
     * @throws ValidationException demande déjà ouverte
     */
    public function cancel(CustomerAccount $account, string $publicId): ChangeOutcome
    {
        $reservation = $this->upcomingOrFail($publicId);

        if (! $this->inDeadline($reservation)) {
            $this->request($account, $reservation, CustomerRequestType::Cancel, []);

            return ChangeOutcome::Requested;
        }

        try {
            $cancelled = app(CloseReservation::class)->cancelOnline($reservation);
        } catch (ReservationException $exception) {
            throw ValidationException::withMessages(['reservation' => $exception->getMessage()]);
        }

        $account->notify(new ReservationUpdateNotification(ReservationUpdateNotification::CANCELLED, $cancelled->number));
        $this->alert->reservationChanged($cancelled);

        return ChangeOutcome::Applied;
    }

    /** Demande de modification ou d'annulation ouverte d'une réservation. */
    public static function openRequest(Reservation $reservation): ?CustomerRequest
    {
        return CustomerRequest::query()->withoutGlobalScopes()
            ->where('reservation_id', $reservation->id)
            ->whereIn('type', [CustomerRequestType::Change->value, CustomerRequestType::Cancel->value])
            ->where('status', CustomerRequestStatus::Open->value)
            ->latest('id')
            ->first();
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    private function request(CustomerAccount $account, Reservation $reservation, CustomerRequestType $type, array $payload): void
    {
        $request = DB::transaction(function () use ($account, $reservation, $type, $payload): CustomerRequest {
            // Ligne de la réservation verrouillée : deux envois simultanés ne créent qu'une demande.
            $locked = Reservation::query()->withoutGlobalScopes()->lockForUpdate()->findOrFail($reservation->id);

            if (! in_array($locked->status, self::UPCOMING, true)) {
                throw ValidationException::withMessages(['reservation' => 'Cette réservation ne peut plus être modifiée en ligne.']);
            }

            if (self::openRequest($locked) !== null) {
                throw ValidationException::withMessages(['reservation' => 'Une demande est déjà en cours pour cette réservation : l\'agence vous répond.']);
            }

            return CustomerRequest::query()->create([
                'customer_account_id' => $account->id,
                'agency_id' => $locked->agency_id,
                'reservation_id' => $locked->id,
                'type' => $type,
                'payload' => $payload,
            ]);
        });

        $account->notify(new ReservationUpdateNotification(ReservationUpdateNotification::CHANGE_REQUESTED, $reservation->number));
        $this->alert->requested($request);
    }

    /**
     * @param  array<string, mixed>  $input
     *
     * @throws ValidationException
     */
    private function period(array $input): Period
    {
        $startsAt = OnlineBooking::date($input[self::FIELD_START] ?? null);
        $endsAt = OnlineBooking::date($input[self::FIELD_END] ?? null);

        $errors = [];
        if ($startsAt === null) {
            $errors[self::FIELD_START] = 'Indiquez la date et l\'heure de départ.';
        }
        if ($endsAt === null) {
            $errors[self::FIELD_END] = 'Indiquez la date et l\'heure de retour.';
        }
        if ($errors !== []) {
            throw ValidationException::withMessages($errors);
        }

        /** @var CarbonImmutable $startsAt */
        /** @var CarbonImmutable $endsAt */
        try {
            $period = new Period($startsAt, $endsAt);
        } catch (InvalidPeriod) {
            throw ValidationException::withMessages([self::FIELD_END => 'Le retour doit être après le départ.']);
        }

        try {
            $this->rules->assert($period, isNew: true);
        } catch (ReservationException $exception) {
            $field = str_starts_with($exception->getMessage(), 'Durée minimale') ? self::FIELD_END : self::FIELD_START;

            throw ValidationException::withMessages([$field => $exception->getMessage()]);
        }

        return $period;
    }

    /**
     * Options de la réservation après la modification : options proposées en ligne cochées
     * (quantité gardée si elle était déjà prise, sinon 1), autres options gardées.
     *
     * @param  array<string, mixed>  $input
     * @return array<int, int>
     */
    private function options(Reservation $reservation, array $input): array
    {
        $current = $reservation->options()->pluck('quantity', 'option_id')->map(fn (mixed $q): int => (int) $q)->all();
        $offered = $this->booking->offeredOptions();
        $offeredIds = $offered->pluck('id')->all();
        $codes = $this->codes($input);

        $options = array_filter($current, fn (int $quantity, int $id): bool => ! in_array($id, $offeredIds, true), ARRAY_FILTER_USE_BOTH);

        foreach ($offered as $option) {
            if (in_array(mb_strtoupper($option->code), $codes, true)) {
                $options[$option->id] = $current[$option->id] ?? 1;
            }
        }

        ksort($options);

        return $options;
    }

    /**
     * @param  array<string, mixed>  $input
     * @return list<string>
     */
    private function codes(array $input): array
    {
        $codes = $input[self::FIELD_OPTIONS] ?? [];

        return is_array($codes) ? array_values(array_map(mb_strtoupper(...), array_filter($codes, 'is_string'))) : [];
    }

    /**
     * @param  array<int, int>  $options
     *
     * @throws ValidationException
     */
    private function quote(Reservation $reservation, Period $period, array $options): PriceQuote
    {
        try {
            return $this->quotes->quote($reservation->vehicle_category_id, $reservation->agency_id, $period, $options);
        } catch (QuoteUnavailable) {
            throw ValidationException::withMessages([self::FIELD_START => 'Aucun tarif pour ces dates : choisissez d\'autres dates ou contactez l\'agence.']);
        }
    }

    /** Indisponibilité : message sans le véhicule affecté (immatriculation interne). */
    private function message(ReservationException|VehicleNotRentable $exception): string
    {
        return $exception instanceof VehicleNotRentable || str_contains(mb_strtolower($exception->getMessage()), 'disponible')
            ? 'Plus de véhicule disponible dans cette catégorie à ces dates : choisissez d\'autres dates ou contactez l\'agence.'
            : $exception->getMessage();
    }

    private function upcoming(string $publicId): ?Reservation
    {
        return $this->portal->owned(Reservation::class)
            ->with('category')
            ->where('ulid', strtolower($publicId))
            ->whereIn('status', array_map(fn (ReservationStatus $s): string => $s->value, self::UPCOMING))
            ->first();
    }

    private function upcomingOrFail(string $publicId): Reservation
    {
        return $this->upcoming($publicId) ?? throw ValidationException::withMessages(['reservation' => 'Cette réservation ne peut plus être modifiée en ligne.']);
    }
}
