<?php

declare(strict_types=1);

namespace App\Notifications\Client;

/**
 * Réponse de l'agence à un message de l'espace client (L-18), pour le client. Texte générique
 * (RG-20) : ni objet ni réponse, lus dans « Messages ».
 */
final class CustomerMessageNotification extends ClientNotification
{
    public const ANSWERED = 'message_answered';

    public const RESOLVED = 'message_resolved';

    /** @var array<string, array{0: string, 1: string}> événement => [titre, texte] */
    public const TEXTS = [
        self::ANSWERED => ['Réponse de l\'agence', 'L\'agence a répondu à votre message. Lisez-la dans « Messages ».'],
        self::RESOLVED => ['Demande close', 'L\'agence a clos votre demande. Le détail est dans « Messages ».'],
    ];

    public function url(): string
    {
        return route('client.messages');
    }
}
