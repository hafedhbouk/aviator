<?php

declare(strict_types=1);

namespace App\Domain\Availability;

use App\Domain\Availability\Exceptions\ReservationException;
use App\Settings\ReservationSettings;
use Carbon\CarbonImmutable;

/**
 * Règles de période d'une réservation (Q90 : vides = désactivées), communes au comptoir
 * (SaveReservation) et à l'espace client (recherche et devis, RG-18) :
 *
 * - une nouvelle réservation ne part pas dans le passé (15 minutes de tolérance) ;
 * - durée minimale `reservations.min_rental_days` ;
 * - préavis `reservations.min_notice_hours` pour une nouvelle réservation.
 *
 * Une réservation déjà commencée peut être prolongée : seule la durée minimale s'applique.
 */
final class ReservationRules
{
    public function __construct(private readonly ReservationSettings $settings) {}

    /**
     * @throws ReservationException règle non respectée, avec son message
     */
    public function assert(Period $period, bool $isNew): void
    {
        $now = CarbonImmutable::now();

        if ($isNew && $period->startsAt->lessThan($now->subMinutes(15))) {
            throw ReservationException::startInPast();
        }

        if ($this->settings->min_rental_days !== null
            && $period->startsAt->diffInMinutes($period->endsAt) < $this->settings->min_rental_days * 1440) {
            throw ReservationException::minRentalDays($this->settings->min_rental_days);
        }

        if ($isNew && $this->settings->min_notice_hours !== null
            && $period->startsAt->lessThan($now->addHours($this->settings->min_notice_hours))) {
            throw ReservationException::minNotice($this->settings->min_notice_hours);
        }
    }
}
