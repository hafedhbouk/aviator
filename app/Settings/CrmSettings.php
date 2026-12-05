<?php

declare(strict_types=1);

namespace App\Settings;

use Spatie\LaravelSettings\Settings;

/**
 * Relation client (module K), modifiable par le super admin.
 */
class CrmSettings extends Settings
{
    /** D60, Q64 : durée de l'accès à une fiche après une recherche exacte, en heures (8). */
    public int $search_grant_hours;

    /** D64 : segment « inactifs » = aucune location depuis ce nombre de mois (6). */
    public int $inactive_months;

    /** D64 : segment « fidèles » = au moins ce nombre de locations sur 12 mois (3). */
    public int $loyal_min_rentals;

    /**
     * D62, Q17 : motifs des recommandations, liste fermée (code => libellé) ; « other »
     * exige un commentaire factuel.
     *
     * @var array<string, string>
     */
    public array $recommendation_reasons;

    /** K-15, Q99 : échéance proposée à l'ouverture d'une réclamation, en jours (3). */
    public int $complaint_due_days;

    public static function group(): string
    {
        return 'crm';
    }
}
