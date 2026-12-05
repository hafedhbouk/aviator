<?php

declare(strict_types=1);

namespace App\Domain\Crm;

use App\Settings\CrmSettings;

/**
 * Motifs des recommandations (D62, Q17) : liste fermée réglée par le super admin
 * (CrmSettings::$recommendation_reasons). Un motif retiré de la liste garde son code sur
 * les recommandations déjà saisies, affiché tel quel.
 */
final class RecommendationReasons
{
    /** Motif libre : commentaire factuel obligatoire. */
    public const OTHER = 'other';

    public function __construct(private readonly CrmSettings $settings) {}

    /**
     * @return array<string, string>
     */
    public function options(): array
    {
        return $this->settings->recommendation_reasons;
    }

    public function label(string $code): string
    {
        return $this->settings->recommendation_reasons[$code] ?? $code;
    }

    /**
     * Motif et commentaire, tels qu'affichés dans l'historique et les alertes.
     */
    public function describe(string $code, ?string $comment): string
    {
        $comment = trim((string) $comment);

        return $comment === '' ? $this->label($code) : $this->label($code).' : '.$comment;
    }
}
