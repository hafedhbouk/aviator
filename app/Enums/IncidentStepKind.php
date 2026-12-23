<?php

declare(strict_types=1);

namespace App\Enums;

/**
 * Étape datée du journal d'un sinistre (avenant « Évolutions du parc », lot E5, D142). Les
 * statuts du sinistre (ouvert, expertisé, indemnisé, clos) ne changent pas ; le journal date
 * ce qui se passe entre eux.
 */
enum IncidentStepKind: string
{
    case InsurerNotified = 'insurer_notified';
    case ExpertVisit = 'expert_visit';
    case QuoteReceived = 'quote_received';
    case RepairStarted = 'repair_started';
    case RepairDone = 'repair_done';
    case InsurerReminded = 'insurer_reminded';
    case PaymentReceived = 'payment_received';
    case Other = 'other';

    public function label(): string
    {
        return match ($this) {
            self::InsurerNotified => 'Déclaration à l\'assureur',
            self::ExpertVisit => 'Passage de l\'expert',
            self::QuoteReceived => 'Devis du garage reçu',
            self::RepairStarted => 'Réparation commencée',
            self::RepairDone => 'Réparation terminée',
            self::InsurerReminded => 'Relance de l\'assureur',
            self::PaymentReceived => 'Indemnité reçue',
            self::Other => 'Autre étape',
        };
    }

    /**
     * Étape qui montre que le dossier avance du côté de l'assureur : elle remet à zéro le délai
     * de relance (Q139).
     */
    public function movesInsurer(): bool
    {
        return in_array($this, [self::InsurerNotified, self::ExpertVisit, self::InsurerReminded, self::PaymentReceived], true);
    }
}
