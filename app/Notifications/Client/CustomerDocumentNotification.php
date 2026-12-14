<?php

declare(strict_types=1);

namespace App\Notifications\Client;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueueAfterCommit;
use Illuminate\Notifications\Notification;
use InvalidArgumentException;

/**
 * Suite de la vérification d'une pièce envoyée en ligne (L-04, D118), pour le client.
 * Textes génériques (RG-20) : ni type de pièce, ni motif (lu dans l'espace client).
 *
 * Canal `database` seulement, comme AccountLinkNotification. TODO(L-20) : canal Web Push.
 */
final class CustomerDocumentNotification extends Notification implements ShouldQueueAfterCommit
{
    use Queueable;

    public const VERIFIED = 'document_verified';

    public const REJECTED = 'document_rejected';

    /** @var array<string, array{0: string, 1: string}> événement => [titre, texte] */
    public const TEXTS = [
        self::VERIFIED => ['Pièce vérifiée', 'Une pièce envoyée depuis votre espace a été vérifiée par l\'agence.'],
        self::REJECTED => ['Pièce à renvoyer', 'Une pièce envoyée depuis votre espace n\'a pas pu être validée. Le motif est dans votre compte.'],
    ];

    public function __construct(public readonly string $event)
    {
        if (! array_key_exists($event, self::TEXTS)) {
            throw new InvalidArgumentException("Événement de pièce inconnu : {$event}.");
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
