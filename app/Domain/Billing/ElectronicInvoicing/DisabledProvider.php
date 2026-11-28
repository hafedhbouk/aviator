<?php

declare(strict_types=1);

namespace App\Domain\Billing\ElectronicInvoicing;

use App\Models\Invoice;

/**
 * Fournisseur par défaut (E13) : désactivé. Il ne transmet rien, ne simule rien et ne
 * rend aucune référence ; toute tentative est refusée.
 */
final class DisabledProvider implements ElectronicInvoicingProvider
{
    public const KEY = 'disabled';

    public function key(): string
    {
        return self::KEY;
    }

    public function isEnabled(): bool
    {
        return false;
    }

    public function submit(Invoice $invoice): SubmissionResult
    {
        throw ElectronicInvoicingDisabled::make();
    }
}
