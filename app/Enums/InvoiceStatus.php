<?php

declare(strict_types=1);

namespace App\Enums;

use App\Support\Ui\PresentsStatus;
use App\Support\Ui\Tone;

/**
 * Statut du document (E11, D56) : brouillon → validée (numéro attribué) → émise
 * (remise au client, PDF figé) → avoir total. « Annulée » seulement pour une facture
 * validée jamais émise, motif à l'appui, numéro conservé (Q79). Une facture émise
 * s'annule par un avoir (E-04, RG-06).
 */
enum InvoiceStatus: string implements PresentsStatus
{
    case Draft = 'draft';
    case Validated = 'validated';
    case Issued = 'issued';
    case Credited = 'credited';
    case Cancelled = 'cancelled';

    public function label(): string
    {
        return match ($this) {
            self::Draft => 'Brouillon',
            self::Validated => 'Validée',
            self::Issued => 'Émise',
            self::Credited => 'Avoir total',
            self::Cancelled => 'Annulée',
        };
    }

    public function color(): string
    {
        return match ($this) {
            self::Draft => 'gray',
            self::Validated => 'info',
            self::Issued => 'success',
            self::Credited => 'warning',
            self::Cancelled => 'danger',
        };
    }

    /**
     * Document verrouillé : tout statut autre que le brouillon (RG-06).
     */
    public function isLocked(): bool
    {
        return $this !== self::Draft;
    }

    public function canBecome(self $next): bool
    {
        return in_array($next, match ($this) {
            self::Draft => [self::Validated],
            self::Validated => [self::Issued, self::Cancelled],
            self::Issued => [self::Credited],
            self::Credited, self::Cancelled => [],
        }, true);
    }

    /**
     * Glyphe affiché avec le libellé (docs/ui/02-composants.md §2).
     * TODO(UI-C4) : glyphe et ton proposés pour Issued, Credited, Cancelled, absents de la maquette.
     */
    public function glyph(): string
    {
        return match ($this) {
            self::Draft => '○',
            self::Validated => '▣',
            self::Issued => '▣',
            self::Credited => '↺',
            self::Cancelled => '×',
        };
    }

    public function tone(): Tone
    {
        return match ($this) {
            self::Draft => Tone::Neutral,
            self::Validated => Tone::Brand,
            self::Issued => Tone::Brand,
            self::Credited => Tone::Info,
            self::Cancelled => Tone::Danger,
        };
    }
}
