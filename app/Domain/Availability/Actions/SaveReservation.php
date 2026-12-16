<?php

declare(strict_types=1);

namespace App\Domain\Availability\Actions;

use App\Domain\Approvals\Actions\CancelPendingApprovals;
use App\Domain\Approvals\Actions\RequestApproval;
use App\Domain\Approvals\ApprovalGate;
use App\Domain\Approvals\Exceptions\ApprovalException;
use App\Domain\Availability\Exceptions\ReservationException;
use App\Domain\Availability\Period;
use App\Domain\Availability\ReservationHold;
use App\Domain\Availability\ReservationRules;
use App\Domain\Crm\CustomerRecordAccess;
use App\Domain\Crm\CustomerRiskGate;
use App\Domain\Crm\Exceptions\CustomerBlocked;
use App\Domain\Fleet\ReservedStatusSync;
use App\Domain\Pricing\PriceQuote;
use App\Domain\Pricing\QuoteCalculator;
use App\Enums\ApprovalStatus;
use App\Enums\ApprovalType;
use App\Enums\ReservationStatus;
use App\Models\ApprovalRequest;
use App\Models\Customer;
use App\Models\Reservation;
use App\Models\ReservationOption;
use App\Models\User;
use App\Models\Vehicle;
use App\Settings\ReservationSettings;
use App\Support\Agency\CurrentAgency;
use App\Support\Money\AmountInput;
use App\Support\Money\Money;
use App\Support\Sequences\SequenceAllocator;
use App\Support\Sequences\SequenceDefinition;
use App\Support\Sequences\SequencePeriod;
use Brick\Math\RoundingMode;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;
use InvalidArgumentException;

/**
 * Crée ou modifie une réservation au comptoir (C-01 à C-07, RG-01, RG-02, RG-13,
 * RG-15, Q36). Le même service servira l'espace client au lot 2 (RG-18).
 *
 * 1. Droits : l'agence de départ est une agence où l'acteur agit (Q37 : seule l'agence
 *    de départ crée) ; une réservation se modifie dans son agence.
 * 2. Client sur liste noire (RG-15, D46) : seulement un brouillon, avec une demande
 *    de dérogation motivée au super admin ; la confirmation exige la dérogation
 *    approuvée pour cette réservation. Le refus ne donne jamais le motif.
 * 3. Règles de réservation facultatives (ReservationRules, Q90 : vides = désactivées) :
 *    durée minimale, préavis ; départ jamais dans le passé.
 * 4. Devis calculé côté serveur (QuoteCalculator) et figé avec la réservation. Une
 *    remise au-delà du seuil (RG-10, D46) ouvre une demande d'approbation motivée ; la
 *    réservation est enregistrée, le départ attendra l'approbation (ApprovalGate).
 *    Une remise inchangée garde sa demande ; une remise modifiée la remplace.
 * 5. Confirmée : capacité et véhicule contrôlés sous verrou (ReservationHold), numéro
 *    `RES-AAAA-NNNNN` attribué dans la même transaction (aucun numéro consommé par un
 *    refus), occupation du véhicule. Brouillon : devis enregistré, sans véhicule ni
 *    capacité retenus ; il expire si `reservations.draft_expiry_hours` est renseigné.
 * 6. Statut « Réservé » du véhicule mis à jour (Q28).
 *
 * Réservation en ligne (D114, D125) : createOnline() et confirmOnline(), mêmes étapes 3 à 5
 * sans utilisateur du back-office ni remise ; la capacité est retenue sous verrou dès
 * « En attente » (RG-21), si bien qu'une réservation en ligne et une réservation au
 * comptoir simultanées n'ont qu'un gagnant (scénario 17).
 */
final class SaveReservation
{
    public const SEQUENCE_PREFIX = 'RES';

    public const CHANNEL_ONLINE = 'online';

    public function __construct(
        private readonly ReservationHold $hold,
        private readonly QuoteCalculator $quotes,
        private readonly CustomerRiskGate $risk,
        private readonly SequenceAllocator $sequences,
        private readonly CurrentAgency $currentAgency,
        private readonly ReservationSettings $settings,
        private readonly ReservedStatusSync $reserved,
        private readonly ApprovalGate $approvals,
        private readonly RequestApproval $requestApproval,
        private readonly CancelPendingApprovals $cancelApprovals,
        private readonly CustomerRecordAccess $records,
        private readonly ReservationRules $rules,
    ) {}

    /**
     * @param  array<string, mixed>  $data  customer_id, agency_id, vehicle_category_id, vehicle_id, starts_at, ends_at,
     *                                      options (identifiant => quantité), discount_amount, pickup_location_id,
     *                                      return_location_id, status (« confirmed » par défaut, ou « draft »),
     *                                      discount_reason (remise au-delà du seuil), override_reason
     *                                      (dérogation à la liste noire)
     */
    public function handle(?Reservation $reservation, array $data, User $actor): Reservation
    {
        if ($reservation !== null && ! in_array($reservation->status, ReservationStatus::open(), true)) {
            throw ReservationException::invalidStatus($reservation->status->label(), 'modification');
        }

        $values = $this->validated($data, $reservation, $actor);

        if (! $actor->can($reservation === null ? 'create' : 'update', $reservation ?? Reservation::class)
            || ! $actor->canActOnAgency($values['agency_id'])) {
            throw ReservationException::notAllowed('les réservations de cette agence');
        }

        $customer = Customer::query()->findOrFail($values['customer_id']);

        // D60, RG-14 : un client choisi doit être accessible à l'utilisateur (recherche exacte,
        // création au comptoir ou document actif dans son agence). Sans ce contrôle, réserver
        // pour un numéro de client deviné ouvrirait sa fiche par « document actif ».
        if (($reservation === null || $reservation->customer_id !== $customer->id) && ! $this->records->allows($actor, $customer)) {
            throw ReservationException::notAllowed('ce client : retrouvez-le d\'abord par la recherche exacte');
        }

        $this->risk->assertComplete($customer);

        $needsOverride = $this->risk->isBlacklisted($customer) && $this->assertOverride($reservation, $values);

        $period = new Period($values['starts_at'], $values['ends_at']);
        $this->rules->assert($period, isNew: $reservation === null);

        $quote = $this->quotes->quote($values['vehicle_category_id'], $values['agency_id'], $period, $values['options'], $values['discount_amount'], allowApproval: true);
        $keepDiscountApproval = $this->keepsDiscountApproval($reservation, $quote);

        if ($quote->discountRequiresApproval && ! $keepDiscountApproval
            && mb_strlen((string) $values['discount_reason']) < RequestApproval::MIN_REASON_LENGTH) {
            throw ApprovalException::reasonRequired('une remise au-delà du seuil de '.$this->quotes->thresholdLabel().' %', RequestApproval::MIN_REASON_LENGTH);
        }

        $previousVehicleId = $reservation?->vehicle_id;

        $saved = DB::transaction(function () use ($reservation, $values, $period, $quote, $actor, $needsOverride, $keepDiscountApproval): Reservation {
            $buffer = 0;

            if ($values['status'] === ReservationStatus::Confirmed) {
                $buffer = $this->hold->check($values['vehicle_category_id'], $values['agency_id'], $period, $values['vehicle_id'], $reservation?->id);
            }

            $reservation ??= new Reservation([
                'number' => $this->sequences->next(new SequenceDefinition(self::SEQUENCE_PREFIX, SequencePeriod::Year, 5)),
                'channel' => 'counter',
                'created_by' => $actor->id,
            ]);

            $reservation->fill([
                'agency_id' => $values['agency_id'],
                'return_agency_id' => $values['agency_id'],
                'pickup_location_id' => $values['pickup_location_id'],
                'return_location_id' => $values['return_location_id'],
                'customer_id' => $values['customer_id'],
                'vehicle_category_id' => $values['vehicle_category_id'],
                'vehicle_id' => $values['vehicle_id'],
                'starts_at' => $period->startsAt,
                'ends_at' => $period->endsAt,
                'status' => $values['status'],
                'quote' => $quote->toArray(),
                'estimated_total_amount' => $quote->totalExcludingTax,
                'discount_amount' => $quote->discountAmount,
                'expires_at' => $this->expiry($values['status']),
            ]);
            $reservation->save();

            $this->saveOptions($reservation, $quote);
            $this->hold->apply($reservation, $buffer);
            $this->syncApprovals($reservation, $quote, $values, $actor, $needsOverride, $keepDiscountApproval);

            return $reservation;
        });

        foreach (array_unique(array_filter([$previousVehicleId, $saved->vehicle_id])) as $vehicleId) {
            $this->reserved->sync(Vehicle::query()->withoutGlobalScopes()->findOrFail($vehicleId));
        }

        return $saved->refresh();
    }

    /**
     * Réservation de l'espace client (D114) : canal `online`, sans véhicule, au prix du
     * devis du comptoir sans remise, statut « En attente » (avec son échéance, RG-21) ou
     * « Confirmée » selon l'appelant. Capacité contrôlée et retenue sous verrou dans les
     * deux cas. Liste noire refusée sans motif ; une fiche à compléter (D125) n'est
     * acceptée qu'en attente : l'agence la complète avant de confirmer.
     *
     * @param  array<int, int>  $options  identifiant de l'option => quantité
     *
     * @throws CustomerBlocked
     * @throws ReservationException
     */
    public function createOnline(Customer $customer, int $agencyId, int $categoryId, Period $period, array $options, ReservationStatus $status, ?CarbonImmutable $expiresAt): Reservation
    {
        if (! in_array($status, [ReservationStatus::Pending, ReservationStatus::Confirmed], true)) {
            throw ReservationException::invalidStatus($status->label(), 'réservation en ligne');
        }

        $this->risk->assertCanRent($customer);

        if ($status === ReservationStatus::Confirmed) {
            $this->risk->assertComplete($customer);
        }

        $this->rules->assert($period, isNew: true);
        $quote = $this->quotes->quote($categoryId, $agencyId, $period, $options);

        return DB::transaction(function () use ($customer, $agencyId, $categoryId, $period, $quote, $status, $expiresAt): Reservation {
            $buffer = $this->hold->check($categoryId, $agencyId, $period, null, null);

            $reservation = new Reservation([
                'number' => $this->sequences->next(new SequenceDefinition(self::SEQUENCE_PREFIX, SequencePeriod::Year, 5)),
                'channel' => self::CHANNEL_ONLINE,
                'created_by' => null,
            ]);
            $reservation->fill([
                'agency_id' => $agencyId,
                'return_agency_id' => $agencyId,
                'customer_id' => $customer->id,
                'vehicle_category_id' => $categoryId,
                'vehicle_id' => null,
                'starts_at' => $period->startsAt,
                'ends_at' => $period->endsAt,
                'status' => $status,
                'quote' => $quote->toArray(),
                'estimated_total_amount' => $quote->totalExcludingTax,
                'discount_amount' => $quote->discountAmount,
                'expires_at' => $status === ReservationStatus::Pending ? $expiresAt : null,
            ]);
            $reservation->save();

            $this->saveOptions($reservation, $quote);
            $this->hold->apply($reservation, $buffer);

            return $reservation->refresh();
        });
    }

    /**
     * Confirmation par l'agence d'une réservation en ligne en attente (D114) : droits sur
     * l'agence, fiche complète (D125), client hors liste noire, capacité contrôlée de
     * nouveau sous verrou. Le devis figé est conservé : le client paie le prix annoncé.
     *
     * @throws CustomerBlocked
     * @throws ReservationException
     */
    public function confirmOnline(Reservation $reservation, User $actor): Reservation
    {
        if (! $actor->can('update', $reservation)) {
            throw ReservationException::notAllowed('les réservations de cette agence');
        }

        $customer = Customer::query()->withoutGlobalScopes()->findOrFail($reservation->customer_id);
        $this->risk->assertCanRent($customer);
        $this->risk->assertComplete($customer);

        $confirmed = DB::transaction(function () use ($reservation): Reservation {
            $locked = Reservation::query()->withoutGlobalScopes()->lockForUpdate()->findOrFail($reservation->id);

            if ($locked->status !== ReservationStatus::Pending || $locked->channel !== self::CHANNEL_ONLINE) {
                throw ReservationException::invalidStatus($locked->status->label(), 'confirmation');
            }

            $buffer = $this->hold->check($locked->vehicle_category_id, $locked->agency_id, new Period($locked->starts_at, $locked->ends_at), $locked->vehicle_id, $locked->id);

            $locked->fill(['status' => ReservationStatus::Confirmed, 'expires_at' => null]);
            $locked->save();
            $this->hold->apply($locked, $buffer);

            return $locked;
        });

        if ($confirmed->vehicle_id !== null) {
            $this->reserved->sync(Vehicle::query()->withoutGlobalScopes()->findOrFail($confirmed->vehicle_id));
        }

        return $confirmed->refresh();
    }

    /**
     * Modification par le client dans le délai en ligne (L-11, D116) : nouvelles dates et
     * options, même agence et même catégorie. Liste noire ou vigilance refusées sans motif
     * (D115) ; règles de période du comptoir ; devis recalculé par le comptoir, sans remise
     * (une réservation remisée se modifie par une demande à l'agence, voir l'appelant) ;
     * capacité et véhicule affecté contrôlés sous verrou, sans compter la réservation
     * elle-même. Une demande « En attente » garde son échéance, au plus tard le départ.
     *
     * @param  array<int, int>  $options  identifiant de l'option => quantité
     *
     * @throws CustomerBlocked
     * @throws ReservationException
     */
    public function changeOnline(Reservation $reservation, Period $period, array $options): Reservation
    {
        $customer = Customer::query()->withoutGlobalScopes()->findOrFail($reservation->customer_id);
        $this->risk->assertCanRent($customer);
        $this->rules->assert($period, isNew: true);
        $quote = $this->quotes->quote($reservation->vehicle_category_id, $reservation->agency_id, $period, $options);

        $saved = DB::transaction(function () use ($reservation, $period, $quote): Reservation {
            $locked = Reservation::query()->withoutGlobalScopes()->lockForUpdate()->findOrFail($reservation->id);

            if (! in_array($locked->status, [ReservationStatus::Pending, ReservationStatus::Confirmed], true)) {
                throw ReservationException::invalidStatus($locked->status->label(), 'modification');
            }

            $buffer = $this->hold->check($locked->vehicle_category_id, $locked->agency_id, $period, $locked->vehicle_id, $locked->id);

            $expiresAt = $locked->status === ReservationStatus::Pending && $locked->expires_at !== null
                ? ($locked->expires_at->greaterThan($period->startsAt) ? $period->startsAt : $locked->expires_at)
                : $locked->expires_at;

            $locked->fill([
                'starts_at' => $period->startsAt,
                'ends_at' => $period->endsAt,
                'quote' => $quote->toArray(),
                'estimated_total_amount' => $quote->totalExcludingTax,
                'discount_amount' => $quote->discountAmount,
                'expires_at' => $expiresAt,
            ]);
            $locked->save();

            $this->saveOptions($locked, $quote);
            $this->hold->apply($locked, $buffer);

            return $locked;
        });

        if ($saved->vehicle_id !== null) {
            $this->reserved->sync(Vehicle::query()->withoutGlobalScopes()->findOrFail($saved->vehicle_id));
        }

        return $saved->refresh();
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array{customer_id: int, agency_id: int, vehicle_category_id: int, vehicle_id: int|null, starts_at: CarbonImmutable, ends_at: CarbonImmutable, options: array<int, int>, discount_amount: Money|null, pickup_location_id: int|null, return_location_id: int|null, status: ReservationStatus, discount_reason: string|null, override_reason: string|null}
     */
    private function validated(array $data, ?Reservation $reservation, User $actor): array
    {
        $agencyId = $data['agency_id'] ?? $reservation->agency_id ?? $this->currentAgency->id($actor) ?? $actor->agency_id;

        $validated = Validator::make([
            'customer_id' => $data['customer_id'] ?? $reservation?->customer_id,
            'agency_id' => $agencyId,
            'vehicle_category_id' => $data['vehicle_category_id'] ?? $reservation?->vehicle_category_id,
            // Modification : un champ absent garde sa valeur actuelle.
            'vehicle_id' => array_key_exists('vehicle_id', $data) ? $data['vehicle_id'] : $reservation?->vehicle_id,
            'starts_at' => $data['starts_at'] ?? $reservation?->starts_at?->format('Y-m-d H:i'),
            'ends_at' => $data['ends_at'] ?? $reservation?->ends_at?->format('Y-m-d H:i'),
            'pickup_location_id' => array_key_exists('pickup_location_id', $data) ? $data['pickup_location_id'] : $reservation?->pickup_location_id,
            'return_location_id' => array_key_exists('return_location_id', $data) ? $data['return_location_id'] : $reservation?->return_location_id,
            'status' => $data['status'] ?? $reservation?->status->value ?? ReservationStatus::Confirmed->value,
        ], [
            'customer_id' => ['required', 'integer', 'exists:customers,id'],
            'agency_id' => ['required', 'integer', 'exists:agencies,id'],
            'vehicle_category_id' => ['required', 'integer', 'exists:vehicle_categories,id'],
            'vehicle_id' => ['nullable', 'integer', 'exists:vehicles,id'],
            'starts_at' => ['required', 'date'],
            'ends_at' => ['required', 'date', 'after:starts_at'],
            'pickup_location_id' => ['nullable', 'integer', 'exists:agency_locations,id'],
            'return_location_id' => ['nullable', 'integer', 'exists:agency_locations,id'],
            'status' => ['required', 'in:'.ReservationStatus::Confirmed->value.','.ReservationStatus::Draft->value],
        ], attributes: [
            'customer_id' => 'client', 'agency_id' => 'agence de départ', 'vehicle_category_id' => 'catégorie',
            'vehicle_id' => 'véhicule', 'starts_at' => 'départ', 'ends_at' => 'retour',
        ])->validate();

        $requestedOptions = array_key_exists('options', $data)
            ? (array) $data['options']
            : ($reservation?->options()->pluck('quantity', 'option_id')->all() ?? []);

        $options = [];
        foreach ($requestedOptions as $optionId => $quantity) {
            if (is_numeric($optionId) && is_numeric($quantity) && (int) $quantity > 0) {
                $options[(int) $optionId] = (int) $quantity;
            }
        }

        try {
            $discount = AmountInput::parse(array_key_exists('discount_amount', $data) ? $data['discount_amount'] : $reservation?->discount_amount);
        } catch (InvalidArgumentException $exception) {
            throw ValidationException::withMessages(['discount_amount' => "Le champ remise : {$exception->getMessage()}"]);
        }

        $timezone = (string) config('app.timezone');

        return [
            'customer_id' => (int) $validated['customer_id'],
            'agency_id' => (int) $validated['agency_id'],
            'vehicle_category_id' => (int) $validated['vehicle_category_id'],
            'vehicle_id' => $validated['vehicle_id'] === null ? null : (int) $validated['vehicle_id'],
            'starts_at' => CarbonImmutable::parse((string) $validated['starts_at'], $timezone),
            'ends_at' => CarbonImmutable::parse((string) $validated['ends_at'], $timezone),
            'options' => $options,
            'discount_amount' => $discount,
            'pickup_location_id' => $validated['pickup_location_id'] === null ? null : (int) $validated['pickup_location_id'],
            'return_location_id' => $validated['return_location_id'] === null ? null : (int) $validated['return_location_id'],
            'status' => ReservationStatus::from((string) $validated['status']),
            'discount_reason' => is_scalar($data['discount_reason'] ?? null) ? trim((string) $data['discount_reason']) : null,
            'override_reason' => is_scalar($data['override_reason'] ?? null) ? trim((string) $data['override_reason']) : null,
        ];
    }

    /**
     * Client sur liste noire : la réservation est-elle permise, et faut-il ouvrir une
     * demande de dérogation ?
     *
     * @param  array{status: ReservationStatus, override_reason: string|null}  $values
     * @return bool vrai s'il faut ouvrir une demande de dérogation
     *
     * @throws CustomerBlocked
     */
    private function assertOverride(?Reservation $reservation, array $values): bool
    {
        if ($reservation !== null && $this->approvals->overrideApproved($reservation, $reservation->override_approval_id)) {
            return false;
        }

        $pending = $reservation !== null && $this->approvals->overridePending($reservation, $reservation->override_approval_id);

        if ($values['status'] !== ReservationStatus::Draft) {
            throw $pending ? CustomerBlocked::overridePending() : CustomerBlocked::blacklisted();
        }

        if ($pending) {
            return false;
        }

        if (mb_strlen((string) $values['override_reason']) < RequestApproval::MIN_REASON_LENGTH) {
            throw CustomerBlocked::blacklisted();
        }

        return true;
    }

    /**
     * Remise au-delà du seuil déjà soumise, au même montant, et pas refusée : la demande
     * en attente ou approuvée reste valable.
     */
    private function keepsDiscountApproval(?Reservation $reservation, PriceQuote $quote): bool
    {
        if ($reservation?->discount_approval_id === null || ! $quote->discountRequiresApproval) {
            return false;
        }

        $request = ApprovalRequest::query()->withoutGlobalScopes()->find($reservation->discount_approval_id);

        return $request !== null
            && in_array($request->status, [ApprovalStatus::Pending, ApprovalStatus::Approved], true)
            && ($request->payload['discount_amount'] ?? null) === $quote->discountAmount->toDecimalString();
    }

    /**
     * Demandes d'approbation de la réservation, dans la transaction de l'enregistrement.
     *
     * @param  array{discount_reason: string|null, override_reason: string|null}  $values
     */
    private function syncApprovals(Reservation $reservation, PriceQuote $quote, array $values, User $actor, bool $needsOverride, bool $keepDiscountApproval): void
    {
        $discountApprovalId = $reservation->discount_approval_id;

        if (! $quote->discountRequiresApproval) {
            $this->cancelApprovals->handle($reservation, ApprovalType::Discount, 'Remise modifiée ou retirée.');
            $discountApprovalId = null;
        } elseif (! $keepDiscountApproval) {
            $subtotal = $quote->subtotal();
            $discountApprovalId = $this->requestApproval->handle(ApprovalType::Discount, $reservation, $reservation->agency_id, [
                'document_number' => $reservation->number,
                'starts_at' => $quote->startsAt->toIso8601String(),
                'ends_at' => $quote->endsAt->toIso8601String(),
                'subtotal_amount' => $subtotal->toDecimalString(),
                'discount_amount' => $quote->discountAmount->toDecimalString(),
                'discount_percent' => (string) $quote->discountAmount->toBigDecimal()->multipliedBy(100)->dividedBy($subtotal->toBigDecimal(), 2, RoundingMode::HalfUp),
                'threshold_percent' => $this->quotes->thresholdLabel(),
                'total_excluding_tax' => $quote->totalExcludingTax->toDecimalString(),
            ], $values['discount_reason'], $actor)->id;
        }

        $overrideApprovalId = $reservation->override_approval_id;

        if ($needsOverride) {
            $overrideApprovalId = $this->requestApproval->handle(ApprovalType::BlacklistOverride, $reservation, $reservation->agency_id, [
                'document_number' => $reservation->number,
                'customer_id' => $reservation->customer_id,
                'starts_at' => $quote->startsAt->toIso8601String(),
                'ends_at' => $quote->endsAt->toIso8601String(),
            ], $values['override_reason'], $actor)->id;
        }

        if ($discountApprovalId !== $reservation->discount_approval_id || $overrideApprovalId !== $reservation->override_approval_id) {
            $reservation->forceFill(['discount_approval_id' => $discountApprovalId, 'override_approval_id' => $overrideApprovalId])->save();
        }
    }

    private function saveOptions(Reservation $reservation, PriceQuote $quote): void
    {
        $reservation->options()->delete();

        foreach ($quote->options as $line) {
            ReservationOption::query()->create([
                'reservation_id' => $reservation->id,
                'option_id' => $line['option_id'],
                'quantity' => $line['quantity'],
                'unit_amount' => $line['unit_amount'],
                'total_amount' => $line['amount'],
            ]);
        }
    }

    private function expiry(ReservationStatus $status): ?CarbonImmutable
    {
        if ($status !== ReservationStatus::Draft || $this->settings->draft_expiry_hours === null) {
            return null;
        }

        return CarbonImmutable::now()->addHours($this->settings->draft_expiry_hours);
    }
}
