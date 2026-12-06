<?php

declare(strict_types=1);

namespace App\Support\Ui;

/**
 * Couleur fixe de chaque agence (docs/ui/01-fondations.md §1.4), utilisée uniquement pour
 * les pastilles, avatars et graphiques d'agence. L'agence n'a pas de colonne « couleur » :
 * la correspondance code → token est faite ici (décision C11). Une agence inconnue reçoit
 * le ton neutre ; aucune couleur n'est générée automatiquement.
 * TODO(UI-C11) : couleur d'une 5ᵉ agence à valider par la direction.
 *
 * Les classes sont écrites en entier pour être trouvées par Tailwind.
 */
final class AgencyColor
{
    private const DOT = [
        'DJE' => 'bg-agency-djerba',
        'SFX' => 'bg-agency-sfax',
        'SOU' => 'bg-agency-sousse',
        'TUN' => 'bg-agency-tunis',
    ];

    private const FILL = [
        'DJE' => 'fill-agency-djerba',
        'SFX' => 'fill-agency-sfax',
        'SOU' => 'fill-agency-sousse',
        'TUN' => 'fill-agency-tunis',
    ];

    public static function dotClass(?string $agencyCode): string
    {
        return self::DOT[$agencyCode] ?? 'bg-neutral';
    }

    /** Remplissage SVG des graphiques d'agence (x-av.chart, D84). */
    public static function fillClass(?string $agencyCode): string
    {
        return self::FILL[$agencyCode] ?? 'fill-neutral';
    }
}
