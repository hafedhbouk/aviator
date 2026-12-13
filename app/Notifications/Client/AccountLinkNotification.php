<?php

declare(strict_types=1);

namespace App\Notifications\Client;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueueAfterCommit;
use Illuminate\Notifications\Notification;
use InvalidArgumentException;

/**
 * Suite du rattachement du compte à une fiche (L-02, D112), pour le client : vérifié ou non.
 * Textes génériques (RG-20) : ni nom de fiche, ni motif. Aucun avis à l'envoi de la demande,
 * pour ne rien révéler de plus que l'écran.
 *
 * Canal `database` seulement, comme ReservationUpdateNotification. TODO(L-20) : canal Web Push.
 */
final class AccountLinkNotification extends Notification implements ShouldQueueAfterCommit
{
    use Queueable;

    public const VERIFIED = 'link_verified';

    public const REFUSED = 'link_refused';

    /** @var array<string, array{0: string, 1: string}> événement => [titre, texte] */
    public const TEXTS = [
        self::VERIFIED => ['Compte rattaché', 'Vos locations et factures de l\'agence apparaissent maintenant dans votre espace.'],
        self::REFUSED => ['Rattachement non effectué', 'L\'agence n\'a pas pu rattacher votre compte. Présentez-vous à l\'agence avec votre pièce d\'identité.'],
    ];

    public function __construct(public readonly string $event)
    {
        if (! array_key_exists($event, self::TEXTS)) {
            throw new InvalidArgumentException("Événement de rattachement inconnu : {$event}.");
        }
    }

    /**
     * @return list<string>
     */
    public function via(object $notifiable): array
    {
        return ['database'];
    }

    /**
     * @return array{event: string, title: string, body: string}
     */
    public function toDatabase(object $notifiable): array
    {
        [$title, $body] = self::TEXTS[$this->event];

        return ['event' => $this->event, 'title' => $title, 'body' => $body];
    }
}
