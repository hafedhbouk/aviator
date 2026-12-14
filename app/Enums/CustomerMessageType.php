<?php

declare(strict_types=1);

namespace App\Enums;

/**
 * Nature d'une demande envoyée depuis l'espace client (C-Messages, L-18).
 */
enum CustomerMessageType: string
{
    case Question = 'question';
    case Complaint = 'complaint';
    case Change = 'change';

    public function label(): string
    {
        return match ($this) {
            self::Question => 'Question',
            self::Complaint => 'Réclamation',
            self::Change => 'Modifier une réservation',
        };
    }

    /** Type de l'interaction du CRM (K-14) ; une réclamation ouvre aussi un suivi (K-15). */
    public function interactionType(): InteractionType
    {
        return $this === self::Complaint ? InteractionType::Complaint : InteractionType::Online;
    }
}
