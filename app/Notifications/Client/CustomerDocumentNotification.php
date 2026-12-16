<?php

declare(strict_types=1);

namespace App\Notifications\Client;

/**
 * Suite de la vérification d'une pièce envoyée en ligne (L-04, D118), pour le client.
 * Textes génériques (RG-20) : ni type de pièce, ni motif (lu dans l'espace client).
 */
final class CustomerDocumentNotification extends ClientNotification
{
    public const VERIFIED = 'document_verified';

    public const REJECTED = 'document_rejected';

    /** @var array<string, array{0: string, 1: string}> événement => [titre, texte] */
    public const TEXTS = [
        self::VERIFIED => ['Pièce vérifiée', 'Une pièce envoyée depuis votre espace a été vérifiée par l\'agence.'],
        self::REJECTED => ['Pièce à renvoyer', 'Une pièce envoyée depuis votre espace n\'a pas pu être validée. Le motif est dans votre compte.'],
    ];

    public function url(): string
    {
        return route('client.account');
    }
}
