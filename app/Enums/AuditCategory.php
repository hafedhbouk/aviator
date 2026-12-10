<?php

declare(strict_types=1);

namespace App\Enums;

use App\Support\Ui\PresentsStatus;
use App\Support\Ui\Tone;

/**
 * Type d'une entrée du journal d'audit (BO-Audit, D92) : pastilles de filtre et pastille de
 * chaque ligne. Les règles de classement sont dans App\Domain\Administration\AuditTrail.
 * « Sécurité » (connexions, opérations de console) est un ajout à la maquette, validé le
 * 09/12/2026.
 */
enum AuditCategory: string implements PresentsStatus
{
    case CustomerData = 'customer_data';
    case AccessDenied = 'access_denied';
    case Approval = 'approval';
    case Rights = 'rights';
    case Finance = 'finance';
    case Security = 'security';
    case Change = 'change';

    /** Ordre des pastilles de BO-Audit. */
    public const FILTERS = [
        self::CustomerData,
        self::Approval,
        self::AccessDenied,
        self::Change,
        self::Finance,
        self::Rights,
        self::Security,
    ];

    public function label(): string
    {
        return match ($this) {
            self::CustomerData => 'Données clients',
            self::AccessDenied => 'Accès refusé',
            self::Approval => 'Approbation',
            self::Rights => 'Droits',
            self::Finance => 'Finance',
            self::Security => 'Sécurité',
            self::Change => 'Modification',
        };
    }

    public function glyph(): string
    {
        return match ($this) {
            self::CustomerData => '◆',
            self::AccessDenied => '!',
            self::Approval => '◷',
            self::Rights => '■',
            self::Finance => '▲',
            self::Security => '▣',
            self::Change => '●',
        };
    }

    public function tone(): Tone
    {
        return match ($this) {
            self::CustomerData => Tone::Approval,
            self::AccessDenied => Tone::Danger,
            self::Approval => Tone::Info,
            self::Rights => Tone::Neutral,
            self::Finance => Tone::Warning,
            self::Security => Tone::Brand,
            self::Change => Tone::Neutral,
        };
    }
}
