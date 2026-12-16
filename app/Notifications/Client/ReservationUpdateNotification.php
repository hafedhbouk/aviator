<?php

declare(strict_types=1);

namespace App\Notifications\Client;

use App\Enums\CustomerNotificationType;

/**
 * Suivi d'une réservation en ligne, pour le client (L-09, D114, D120) : demande reçue,
 * confirmée, refusée ou expirée ; demande de prolongation envoyée, acceptée ou non (L-15) ;
 * modification ou annulation faite dans le délai, ou demandée à l'agence au-delà (L-11).
 * `reservation` porte le numéro du document : réservation, ou contrat pour une prolongation. Textes génériques (RG-20) : ni montant, ni dates, ni motif ;
 * l'espace client montre le détail au titulaire.
 */
final class ReservationUpdateNotification extends ClientNotification
{
    public const RECEIVED = 'received';

    public const CONFIRMED = 'confirmed';

    public const REFUSED = 'refused';

    public const EXPIRED = 'expired';

    public const EXTENSION_REQUESTED = 'extension_requested';

    public const EXTENSION_ACCEPTED = 'extension_accepted';

    public const EXTENSION_REFUSED = 'extension_refused';

    public const CHANGED = 'changed';

    public const CANCELLED = 'cancelled';

    public const CHANGE_REQUESTED = 'change_requested';

    public const CHANGE_ACCEPTED = 'change_accepted';

    public const CHANGE_REFUSED = 'change_refused';

    /** @var array<string, array{0: string, 1: string}> événement => [titre, texte] */
    public const TEXTS = [
        self::RECEIVED => ['Demande de réservation envoyée', 'L\'agence vous répond dès que possible.'],
        self::CONFIRMED => ['Réservation confirmée', 'Votre réservation est confirmée. Vous réglez à l\'agence, au départ.'],
        self::REFUSED => ['Demande de réservation non acceptée', 'L\'agence n\'a pas pu accepter votre demande. Contactez-la pour trouver une solution.'],
        self::EXPIRED => ['Demande de réservation expirée', 'Votre demande n\'a pas reçu de réponse à temps. Vous pouvez faire une nouvelle recherche.'],
        self::EXTENSION_REQUESTED => ['Demande de prolongation envoyée', 'L\'agence vous répond dès que possible.'],
        self::EXTENSION_ACCEPTED => ['Prolongation acceptée', 'Votre location est prolongée. Le complément se règle à l\'agence, au retour.'],
        self::EXTENSION_REFUSED => ['Prolongation non acceptée', 'L\'agence n\'a pas pu accepter votre demande. Rapportez le véhicule à la date prévue ou contactez-la.'],
        self::CHANGED => ['Réservation modifiée', 'Votre réservation est modifiée. Le nouveau prix est dans votre espace.'],
        self::CANCELLED => ['Réservation annulée', 'Votre réservation est annulée.'],
        self::CHANGE_REQUESTED => ['Demande envoyée à l\'agence', 'L\'agence vous répond dès que possible.'],
        self::CHANGE_ACCEPTED => ['Demande acceptée', 'L\'agence a accepté votre demande. Le détail est dans votre espace.'],
        self::CHANGE_REFUSED => ['Demande non acceptée', 'L\'agence n\'a pas pu accepter votre demande. Votre réservation reste inchangée.'],
    ];

    public function __construct(string $event, public readonly string $reservationNumber)
    {
        parent::__construct($event);
    }

    public function preference(): ?CustomerNotificationType
    {
        return $this->event === self::CONFIRMED ? CustomerNotificationType::ReservationConfirmed : null;
    }

    public function url(): string
    {
        return route('client.rentals');
    }

    /**
     * @return array<string, string>
     */
    protected function extra(): array
    {
        return ['reservation' => $this->reservationNumber];
    }
}
