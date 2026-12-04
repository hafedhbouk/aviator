<?php

declare(strict_types=1);

namespace App\Enums;

/**
 * Statut d'une recommandation, figé à sa création (ajout seul, RG-16) : seule une
 * recommandation « effective » compte. Une proposition de liste noire (K-11, D61) reste
 * « proposée » : la décision du super admin est portée par sa demande d'approbation
 * (`approval_request_id`) ; validée, elle ajoute une recommandation effective.
 */
enum RecommendationStatus: string
{
    case Effective = 'effective';
    case Proposed = 'proposed';
}
