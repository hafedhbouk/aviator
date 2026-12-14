<?php

declare(strict_types=1);

namespace App\Notifications\Client;

/**
 * Suite du rattachement du compte à une fiche (L-02, D112), pour le client : vérifié ou non.
 * Textes génériques (RG-20) : ni nom de fiche, ni motif. Aucun avis à l'envoi de la demande,
 * pour ne rien révéler de plus que l'écran.
 */
final class AccountLinkNotification extends ClientNotification
{
    public const VERIFIED = 'link_verified';

    public const REFUSED = 'link_refused';

    /** @var array<string, array{0: string, 1: string}> événement => [titre, texte] */
    public const TEXTS = [
        self::VERIFIED => ['Compte rattaché', 'Vos locations et factures de l\'agence apparaissent maintenant dans votre espace.'],
        self::REFUSED => ['Rattachement non effectué', 'L\'agence n\'a pas pu rattacher votre compte. Présentez-vous à l\'agence avec votre pièce d\'identité.'],
    ];

    public function url(): string
    {
        return route('client.rentals');
    }
}
