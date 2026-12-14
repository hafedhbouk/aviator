<?php

declare(strict_types=1);

namespace App\Enums;

/**
 * Les cinq événements de L-20 que le client règle dans « Notifications et préférences »
 * (C-Compte, D120), dans l'ordre de la maquette. Les autres avis (réponses de l'agence à ses
 * demandes) suivent toujours : ils répondent à une action du client.
 */
enum CustomerNotificationType: string
{
    case ReservationConfirmed = 'reservation_confirmed';
    case DepartureReminder = 'departure_reminder';
    case ReturnReminder = 'return_reminder';
    case InvoiceAvailable = 'invoice_available';
    case DepositRefunded = 'deposit_refunded';

    public function label(): string
    {
        return match ($this) {
            self::ReservationConfirmed => 'Confirmation de réservation',
            self::DepartureReminder => 'Rappel la veille du départ',
            self::ReturnReminder => 'Rappel de retour',
            self::InvoiceAvailable => 'Facture disponible',
            self::DepositRefunded => 'Restitution de caution',
        };
    }
}
