<?php

declare(strict_types=1);

namespace App\Support\Ui;

/**
 * Statut affichable par <x-av.badge> : toujours glyphe + libellé, jamais la couleur seule
 * (docs/ui/02-composants.md §2, 05-accessibilite §1). La vue ne traduit jamais un statut.
 */
interface PresentsStatus
{
    public function label(): string;

    /** Glyphe de la maquette (● ◆ ▶ ▲ ■ × ○ → ◌ ! ▣ ◐ ↺ ★ ◷). */
    public function glyph(): string;

    public function tone(): Tone;
}
