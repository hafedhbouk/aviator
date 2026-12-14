<?php

declare(strict_types=1);

namespace App\Notifications\Client;

use App\Domain\CustomerPortal\Rentals\MyRentals;
use App\Enums\CustomerNotificationType;

/**
 * Avis de location au client (L-20, D120) : rappel la veille du départ, rappel la veille du
 * retour, facture disponible, caution restituée. Quatre des cinq événements réglables (le
 * cinquième, la confirmation de réservation, est dans ReservationUpdateNotification).
 * Textes génériques (RG-20) : ni date, ni heure, ni montant, ni agence ; l'espace client
 * montre le détail au titulaire. `document` : numéro de la réservation, du contrat ou de la
 * facture, pour le centre de notifications.
 */
final class RentalNoticeNotification extends ClientNotification
{
    public const DEPARTURE_REMINDER = 'departure_reminder';

    public const RETURN_REMINDER = 'return_reminder';

    public const INVOICE_AVAILABLE = 'invoice_available';

    public const DEPOSIT_REFUNDED = 'deposit_refunded';

    /** @var array<string, array{0: string, 1: string}> événement => [titre, texte] */
    public const TEXTS = [
        self::DEPARTURE_REMINDER => ['Départ demain', 'Votre location commence demain. L\'heure et l\'agence sont dans votre espace.'],
        self::RETURN_REMINDER => ['Retour demain', 'Votre location se termine demain. L\'heure et l\'agence de retour sont dans votre espace.'],
        self::INVOICE_AVAILABLE => ['Facture disponible', 'Une nouvelle facture est disponible dans votre espace.'],
        self::DEPOSIT_REFUNDED => ['Caution restituée', 'L\'agence a enregistré la restitution de votre caution. Le détail est dans votre espace.'],
    ];

    public function __construct(string $event, public readonly string $documentNumber)
    {
        parent::__construct($event);
    }

    public function preference(): CustomerNotificationType
    {
        return match ($this->event) {
            self::DEPARTURE_REMINDER => CustomerNotificationType::DepartureReminder,
            self::RETURN_REMINDER => CustomerNotificationType::ReturnReminder,
            self::INVOICE_AVAILABLE => CustomerNotificationType::InvoiceAvailable,
            default => CustomerNotificationType::DepositRefunded,
        };
    }

    public function url(): string
    {
        return match ($this->event) {
            self::DEPARTURE_REMINDER => route('client.rentals', ['onglet' => MyRentals::TAB_UPCOMING]),
            self::RETURN_REMINDER => route('client.rentals', ['onglet' => MyRentals::TAB_CURRENT]),
            default => route('client.invoices'),
        };
    }

    /**
     * @return array<string, string>
     */
    protected function extra(): array
    {
        return ['document' => $this->documentNumber];
    }
}
