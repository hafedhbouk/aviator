<?php

declare(strict_types=1);

namespace App\Enums;

use App\Support\Ui\PresentsStatus;
use App\Support\Ui\Tone;

/**
 * Statut d'une réclamation (K-15, BO-CRM) : ouverte, en cours, traitée. Traitée : date de
 * traitement et suite donnée obligatoires ; une réclamation traitée peut être rouverte.
 */
enum ComplaintStatus: string implements PresentsStatus
{
    case Open = 'open';
    case InProgress = 'in_progress';
    case Resolved = 'resolved';

    public function label(): string
    {
        return match ($this) {
            self::Open => 'Ouverte',
            self::InProgress => 'En cours',
            self::Resolved => 'Traitée',
        };
    }

    /** Glyphes de la maquette BO-CRM (● Ouverte, ◆ En cours, ● Traitée). */
    public function glyph(): string
    {
        return match ($this) {
            self::Open => '●',
            self::InProgress => '◆',
            self::Resolved => '●',
        };
    }

    public function tone(): Tone
    {
        return match ($this) {
            self::Open => Tone::Warning,
            self::InProgress => Tone::Info,
            self::Resolved => Tone::Success,
        };
    }

    /**
     * @return list<self>
     */
    public static function pending(): array
    {
        return [self::Open, self::InProgress];
    }
}
