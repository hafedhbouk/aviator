<?php

declare(strict_types=1);

namespace App\Domain\CustomerPortal\Booking;

/**
 * Issue d'une réservation en ligne (C-Devis, `client.booking-result`, L-09, L-12, D115).
 * « Contactez l'agence » couvre toute cause de refus, sans motif (D115).
 */
enum BookingOutcome: string
{
    case Confirmed = 'confirmed';
    case Pending = 'pending';
    case ContactAgency = 'contact_agency';
}
