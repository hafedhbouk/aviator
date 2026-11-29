<?php

declare(strict_types=1);

namespace App\Enums;

/**
 * Statut électronique d'une facture (E13, référentiel §7.4) : non transmise tant
 * qu'aucun connecteur n'est activé ; transmise, acceptée (référence unique, accusé) ou
 * rejetée une fois le connecteur TEIF / TTN livré (avenant séparé, Q16, Q84).
 */
enum ElectronicInvoiceStatus: string
{
    case NotSubmitted = 'not_submitted';
    case Pending = 'pending';
    case Accepted = 'accepted';
    case Rejected = 'rejected';

    public function label(): string
    {
        return match ($this) {
            self::NotSubmitted => 'Non transmise',
            self::Pending => 'Transmise, en attente',
            self::Accepted => 'Acceptée',
            self::Rejected => 'Rejetée',
        };
    }
}
