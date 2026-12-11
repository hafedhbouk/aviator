<?php

declare(strict_types=1);

namespace App\Enums;

use App\Support\Ui\PresentsStatus;
use App\Support\Ui\Tone;

/**
 * État d'un lot de reprise (D95) : simulé (rien d'écrit), en cours (paquets de lignes,
 * reprenable), importé.
 */
enum MigrationRunStatus: string implements PresentsStatus
{
    case Simulated = 'simulated';
    case Importing = 'importing';
    case Imported = 'imported';

    public function label(): string
    {
        return match ($this) {
            self::Simulated => 'Simulé',
            self::Importing => 'Import en cours',
            self::Imported => 'Importé',
        };
    }

    public function glyph(): string
    {
        return match ($this) {
            self::Simulated => '◆',
            self::Importing => '●',
            self::Imported => '✓',
        };
    }

    public function tone(): Tone
    {
        return match ($this) {
            self::Simulated => Tone::Info,
            self::Importing => Tone::Warning,
            self::Imported => Tone::Success,
        };
    }
}
