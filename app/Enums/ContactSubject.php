<?php

declare(strict_types=1);

namespace App\Enums;

/**
 * Sujet d'un message du formulaire de contact (lot R5, plan du site §2) : choisi par le
 * visiteur, ou proposé par le lien « Demander un devis » d'un service (Q128). Ces services ne se
 * réservent pas en ligne : la demande arrive à l'agence avec son sujet.
 */
enum ContactSubject: string
{
    case Rental = 'location';
    case LongTerm = 'longue-duree';
    case Chauffeur = 'chauffeur';
    case Transfer = 'transfert';
    case Delivery = 'livraison';
    case Business = 'entreprise';
    case Other = 'autre';

    public function label(): string
    {
        return match ($this) {
            self::Rental => 'Location de voiture',
            self::LongTerm => 'Location longue durée',
            self::Chauffeur => 'Location avec chauffeur',
            self::Transfer => 'Transfert aéroport ou hôtel',
            self::Delivery => 'Livraison du véhicule',
            self::Business => 'Devis pour une entreprise',
            self::Other => 'Autre question',
        };
    }

    /**
     * @return array<string, string>
     */
    public static function options(): array
    {
        $options = [];

        foreach (self::cases() as $case) {
            $options[$case->value] = $case->label();
        }

        return $options;
    }
}
