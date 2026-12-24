<?php

declare(strict_types=1);

namespace App\Enums;

use App\Support\Ui\PresentsStatus;
use App\Support\Ui\Tone;

/**
 * État d'une amende (avenant « Évolutions du parc », lot E6). La refacturation au client
 * n'existe pas tant que Q135 n'est pas levée (clause du contrat, traitement fiscal).
 */
enum FineStatus: string implements PresentsStatus
{
    case Pending = 'pending';
    case DriverDesignated = 'driver_designated';
    case ChargedToAviator = 'charged_to_aviator';
    case Contested = 'contested';
    case Paid = 'paid';
    case Cancelled = 'cancelled';

    public function label(): string
    {
        return match ($this) {
            self::Pending => 'À traiter',
            self::DriverDesignated => 'Conducteur désigné',
            self::ChargedToAviator => 'À la charge d\'Aviator',
            self::Contested => 'Contestée',
            self::Paid => 'Payée par Aviator',
            self::Cancelled => 'Annulée',
        };
    }

    public function glyph(): string
    {
        return match ($this) {
            self::Pending => '○',
            self::DriverDesignated => '▶',
            self::ChargedToAviator => '!',
            self::Contested => '◆',
            self::Paid => '✓',
            self::Cancelled => '●',
        };
    }

    public function tone(): Tone
    {
        return match ($this) {
            self::Pending => Tone::Warning,
            self::DriverDesignated => Tone::Info,
            self::ChargedToAviator => Tone::Danger,
            self::Contested => Tone::Approval,
            self::Paid => Tone::Success,
            self::Cancelled => Tone::Neutral,
        };
    }

    /** Une échéance de paiement court encore : l'alerte peut partir. */
    public function awaitsPayment(): bool
    {
        return in_array($this, [self::Pending, self::ChargedToAviator, self::Contested], true);
    }

    /**
     * Décisions possibles depuis cet état (le paiement se note à part).
     *
     * @return list<self>
     */
    public function decisions(): array
    {
        return match ($this) {
            self::Pending, self::Contested => array_values(array_filter([self::DriverDesignated, self::ChargedToAviator, self::Contested, self::Cancelled], fn (self $to): bool => $to !== $this)),
            default => [],
        };
    }
}
