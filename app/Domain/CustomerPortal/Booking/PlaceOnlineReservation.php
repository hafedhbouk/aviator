<?php

declare(strict_types=1);

namespace App\Domain\CustomerPortal\Booking;

use App\Domain\Availability\Actions\SaveReservation;
use App\Domain\Availability\Exceptions\ReservationException;
use App\Domain\Crm\CustomerRiskGate;
use App\Domain\Crm\Exceptions\CustomerBlocked;
use App\Domain\CustomerPortal\Booking\Exceptions\CategoryUnavailable;
use App\Domain\CustomerPortal\Referral\Referrals;
use App\Domain\Notifications\OnlineReservationAlert;
use App\Enums\CustomerType;
use App\Enums\ReservationStatus;
use App\Models\Customer;
use App\Models\CustomerAccount;
use App\Notifications\Client\ReservationUpdateNotification;
use App\Settings\OnlineSettings;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use LogicException;

/**
 * Réservation de l'espace client (L-09, L-12, RG-21, D113 à D115, D125), sans paiement.
 *
 * 1. Devis recalculé par OnlineBooking (mêmes services qu'au comptoir, RG-18).
 * 2. Fiche client : celle du compte, sinon une fiche créée à partir du compte (nom,
 *    e-mail, téléphone), agence d'origine = agence de départ, marquée « à compléter »
 *    (D125) ; une seule fiche par compte, sous verrou de la ligne du compte.
 * 3. Client sur liste noire ou en vigilance (L-12, scénario 20) : aucune réservation, même
 *    en attente ; issue « Contactez l'agence » sans motif (D115) ; refus journalisé pour
 *    le back-office.
 * 4. Statut : « Confirmée » seulement si la confirmation immédiate est réglée
 *    (`online.auto_confirm`, Q22), l'e-mail du compte vérifié (D113) et la fiche complète
 *    (D125) ; sinon « En attente », échéance `online.pending_expiry_hours` (RG-21), au plus
 *    tard au départ.
 * 5. SaveReservation::createOnline : capacité retenue sous verrou ; la dernière place prise
 *    entre-temps donne CategoryUnavailable::justTaken (scénario 17).
 * 6. Client prévenu (centre de notifications) ; agence prévenue d'une demande en attente.
 */
final class PlaceOnlineReservation
{
    public function __construct(
        private readonly OnlineBooking $booking,
        private readonly SaveReservation $reservations,
        private readonly CustomerRiskGate $risk,
        private readonly OnlineSettings $settings,
        private readonly OnlineReservationAlert $alert,
    ) {}

    /**
     * @param  list<string>  $optionCodes
     *
     * @throws CategoryUnavailable catégorie non disponible, ou dernière place prise entre-temps
     */
    public function handle(CustomerAccount $account, SearchCriteria $criteria, string $categoryCode, array $optionCodes): BookingResult
    {
        if (! $account->isActive()) {
            throw new LogicException('Réservation en ligne d\'un compte fermé.');
        }

        $quote = $this->booking->quote($criteria, $categoryCode, $optionCodes);
        $priced = $quote->priceQuote;
        $customer = $this->customerOf($account, $priced->agencyId);

        if ($this->risk->isBlacklisted($customer) || $this->risk->isWatched($customer)) {
            return $this->contactAgency($customer, $criteria, $this->risk->isBlacklisted($customer) ? 'blacklist' : 'watch');
        }

        $confirm = $this->settings->auto_confirm && $account->email_verified_at !== null && ! $customer->needs_completion;
        $status = $confirm ? ReservationStatus::Confirmed : ReservationStatus::Pending;
        $expiresAt = $confirm ? null : $this->expiry($criteria);

        $options = [];
        foreach ($priced->options as $line) {
            $options[$line['option_id']] = $line['quantity'];
        }

        try {
            $reservation = $this->reservations->createOnline($customer, $priced->agencyId, $priced->vehicleCategoryId, $criteria->period, $options, $status, $expiresAt);
        } catch (CustomerBlocked) {
            return $this->contactAgency($customer, $criteria, 'blacklist');
        } catch (ReservationException) {
            throw CategoryUnavailable::justTaken();
        }

        $account->notify(new ReservationUpdateNotification(
            $confirm ? ReservationUpdateNotification::CONFIRMED : ReservationUpdateNotification::RECEIVED,
            $reservation->number,
        ));

        if (! $confirm) {
            $this->alert->requested($reservation);
        }

        return new BookingResult(
            outcome: $confirm ? BookingOutcome::Confirmed : BookingOutcome::Pending,
            agency: $criteria->agency,
            number: $reservation->number,
            categoryName: $quote->category->name,
            startsAt: $criteria->period->startsAt,
            endsAt: $criteria->period->endsAt,
            amountDue: $quote->amountDue(),
            deposit: $quote->deposit,
            expiresAt: $reservation->expires_at,
        );
    }

    private function customerOf(CustomerAccount $account, int $agencyId): Customer
    {
        return DB::transaction(function () use ($account, $agencyId): Customer {
            $locked = CustomerAccount::query()->lockForUpdate()->findOrFail($account->id);

            if ($locked->customer_id !== null) {
                return Customer::query()->withoutGlobalScopes()->findOrFail($locked->customer_id);
            }

            [$first, $last] = self::splitName($locked->name);

            $customer = new Customer;
            $customer->forceFill([
                'type' => CustomerType::Individual->value,
                'first_name' => $first,
                'last_name' => $last,
                'email' => $locked->email,
                'phone' => $locked->phone,
                'origin_agency_id' => $agencyId,
                'acquisition_source' => 'réservation en ligne',
                // Parrainage (L-22, K-13) : compte inscrit par le lien d'un client.
                'referrer_customer_id' => Referrals::referrerCustomerId($locked),
                'needs_completion' => true,
                'created_by' => null,
            ])->save();

            $locked->forceFill(['customer_id' => $customer->id])->save();
            $account->setRawAttributes($locked->getAttributes(), sync: true);

            activity('audit')
                ->performedOn($customer)
                ->event('online_customer_created')
                ->withProperties(['customer_account' => $locked->ulid])
                ->log('Fiche créée depuis l\'espace client, à compléter par l\'agence');

            return $customer;
        });
    }

    private function contactAgency(Customer $customer, SearchCriteria $criteria, string $cause): BookingResult
    {
        // Journal du back-office seulement : le client ne lit jamais la cause (D115).
        activity('audit')
            ->performedOn($customer)
            ->event('online_booking_refused')
            ->withProperties(['agency' => $criteria->agency->code, 'cause' => $cause])
            ->log('Réservation en ligne refusée : client orienté vers l\'agence');

        return new BookingResult(BookingOutcome::ContactAgency, $criteria->agency);
    }

    private function expiry(SearchCriteria $criteria): CarbonImmutable
    {
        $expiry = CarbonImmutable::now()->addHours($this->settings->pending_expiry_hours);

        return $expiry->greaterThan($criteria->period->startsAt) ? $criteria->period->startsAt : $expiry;
    }

    /**
     * @return array{0: string|null, 1: string}
     */
    private static function splitName(string $name): array
    {
        $parts = preg_split('/\s+/u', trim($name)) ?: [];
        $parts = array_values(array_filter($parts, fn (string $part): bool => $part !== ''));

        if (count($parts) < 2) {
            return [null, $parts[0] ?? 'Client en ligne'];
        }

        $first = array_shift($parts);

        return [$first, implode(' ', $parts)];
    }
}
