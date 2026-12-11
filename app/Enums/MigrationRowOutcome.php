<?php

declare(strict_types=1);

namespace App\Enums;

use App\Support\Ui\PresentsStatus;
use App\Support\Ui\Tone;

/**
 * Résultat d'une ligne d'un fichier de reprise (D95) : importée ; ignorée parce que
 * l'objet existe déjà (référence d'origine déjà importée, ou objet saisi à la main) ;
 * rejetée (anomalie, ou règle métier refusée à l'import).
 */
enum MigrationRowOutcome: string implements PresentsStatus
{
    case Imported = 'imported';
    case Skipped = 'skipped';
    case Rejected = 'rejected';

    public function label(): string
    {
        return match ($this) {
            self::Imported => 'Importée',
            self::Skipped => 'Déjà présente, ignorée',
            self::Rejected => 'Rejetée',
        };
    }

    /** Libellé au rapport de simulation, où rien n'est encore importé. */
    public function simulationLabel(): string
    {
        return $this === self::Imported ? 'Prête' : $this->label();
    }

    public function glyph(): string
    {
        return match ($this) {
            self::Imported => '✓',
            self::Skipped => '▲',
            self::Rejected => '■',
        };
    }

    public function tone(): Tone
    {
        return match ($this) {
            self::Imported => Tone::Success,
            self::Skipped => Tone::Warning,
            self::Rejected => Tone::Danger,
        };
    }

    /** Traitement affiché dans le tableau des anomalies et dans le rapport. */
    public function treatment(): string
    {
        return match ($this) {
            self::Imported => 'Import',
            self::Skipped => 'Non importée : l\'objet existant est conservé, jamais écrasé',
            self::Rejected => 'Ligne rejetée : corrigez le fichier, puis contrôlez-le de nouveau',
        };
    }
}
