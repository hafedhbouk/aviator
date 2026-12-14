<?php

declare(strict_types=1);

namespace App\Notifications\Client;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueueAfterCommit;
use Illuminate\Notifications\Notification;
use InvalidArgumentException;

/**
 * Réponse de l'agence à un message de l'espace client (L-18), pour le client. Texte générique
 * (RG-20) : ni objet ni réponse, lus dans « Messages ».
 *
 * Canal `database` seulement, comme CustomerDocumentNotification. TODO(L-20) : canal Web Push.
 */
final class CustomerMessageNotification extends Notification implements ShouldQueueAfterCommit
{
    use Queueable;

    public const ANSWERED = 'message_answered';

    public const RESOLVED = 'message_resolved';

    /** @var array<string, array{0: string, 1: string}> événement => [titre, texte] */
    public const TEXTS = [
        self::ANSWERED => ['Réponse de l\'agence', 'L\'agence a répondu à votre message. Lisez-la dans « Messages ».'],
        self::RESOLVED => ['Demande close', 'L\'agence a clos votre demande. Le détail est dans « Messages ».'],
    ];

    public function __construct(public readonly string $event)
    {
        if (! array_key_exists($event, self::TEXTS)) {
            throw new InvalidArgumentException("Événement de message inconnu : {$event}.");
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
