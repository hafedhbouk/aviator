<?php

declare(strict_types=1);

namespace App\Enums;

use App\Support\Ui\PresentsStatus;
use App\Support\Ui\Tone;

/**
 * Statut de paiement d'une facture (E11, D56) : toujours calculé depuis les
 * imputations des encaissements et des avoirs, jamais saisi.
 */
enum PaymentStatus: string implements PresentsStatus
{
    case Unpaid = 'unpaid';
    case PartiallyPaid = 'partially_paid';
    case Paid = 'paid';

    public function label(): string
    {
        return match ($this) {
            self::Unpaid => 'Non payée',
            self::PartiallyPaid => 'Partiellement payée',
            self::Paid => 'Payée',
        };
    }

    public function color(): string
    {
        return match ($this) {
            self::Unpaid => 'danger',
            self::PartiallyPaid => 'warning',
            self::Paid => 'success',
        };
    }

    /**
     * Glyphe affiché avec le libellé (docs/ui/02-composants.md §2).
     * TODO(UI-C4) : glyphe et ton proposés pour Unpaid, absents de la maquette.
     */
    public function glyph(): string
    {
        return match ($this) {
            self::Unpaid => '▲',
            self::PartiallyPaid => '◐',
            self::Paid => '●',
        };
    }

    public function tone(): Tone
    {
        return match ($this) {
            self::Unpaid => Tone::Warning,
            self::PartiallyPaid => Tone::Warning,
            self::Paid => Tone::Success,
        };
    }
}
