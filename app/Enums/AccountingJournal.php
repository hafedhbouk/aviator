<?php

declare(strict_types=1);

namespace App\Enums;

/**
 * Journaux pour l'expert-comptable (H-01 à H-04, référentiel v1.0 §9.1 à §9.5, D71).
 */
enum AccountingJournal: string
{
    case Sales = 'sales';
    case CreditNotes = 'credit_notes';
    case Payments = 'payments';
    case Deposits = 'deposits';
    case Expenses = 'expenses';

    public function label(): string
    {
        return match ($this) {
            self::Sales => 'Ventes',
            self::CreditNotes => 'Avoirs',
            self::Payments => 'Encaissements',
            self::Deposits => 'Cautions',
            self::Expenses => 'Dépenses',
        };
    }
}
