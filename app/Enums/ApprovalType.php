<?php

declare(strict_types=1);

namespace App\Enums;

/**
 * Objet d'une demande d'approbation au super admin (D46, Q52). Phase 5 : remise au-delà
 * du seuil (RG-10) et dérogation à la liste noire (RG-15). Phase 6 : retenue sur
 * caution (F-05, D58, toute retenue). Phase 7 : proposition de liste noire (K-11, D61),
 * dont l'objet est le client. Avenant « Évolutions du parc », lot E7 : transfert d'un
 * véhicule entre agences (Q138), dont l'objet est le transfert.
 */
enum ApprovalType: string
{
    case Discount = 'discount';
    case BlacklistOverride = 'blacklist_override';
    case Retention = 'retention';
    case Blacklist = 'blacklist';
    case Transfer = 'transfer';

    public function label(): string
    {
        return match ($this) {
            self::Discount => 'Remise au-delà du seuil',
            self::BlacklistOverride => 'Dérogation à la liste noire',
            self::Retention => 'Retenue sur caution',
            self::Blacklist => 'Proposition de liste noire',
            self::Transfer => 'Transfert entre agences',
        };
    }

    /** Libellé court du message de décision : « Remise approuvée » (BO-Dashboard-SA, état « Succès »). */
    public function shortLabel(): string
    {
        return match ($this) {
            self::Discount => 'Remise',
            self::Retention => 'Retenue sur caution',
            self::BlacklistOverride => 'Dérogation',
            self::Blacklist => 'Liste noire',
            self::Transfer => 'Transfert',
        };
    }
}
