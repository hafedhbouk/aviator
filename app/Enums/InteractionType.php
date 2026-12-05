<?php

declare(strict_types=1);

namespace App\Enums;

/**
 * Type d'une interaction avec un client (K-14) : appels, e-mails, visites, réclamations,
 * litiges. Une réclamation ou un litige ouvre aussi un suivi de réclamation (K-15).
 */
enum InteractionType: string
{
    case CallIn = 'call_in';
    case CallOut = 'call_out';
    case Email = 'email';
    case Visit = 'visit';
    case Complaint = 'complaint';
    case Dispute = 'dispute';

    public function label(): string
    {
        return match ($this) {
            self::CallIn => 'Appel entrant',
            self::CallOut => 'Appel sortant',
            self::Email => 'E-mail',
            self::Visit => 'Visite',
            self::Complaint => 'Réclamation',
            self::Dispute => 'Litige',
        };
    }

    /** Ouvre un suivi de réclamation (responsable, statut, échéance, délai). */
    public function opensComplaint(): bool
    {
        return $this === self::Complaint || $this === self::Dispute;
    }
}
