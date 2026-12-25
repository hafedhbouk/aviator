<?php

declare(strict_types=1);

namespace App\Domain\Maintenance;

use App\Enums\IncidentStatus;
use App\Models\Incident;
use App\Support\Audit\StatusChanges;
use App\Support\Ui\Progress;
use App\Support\Ui\ProgressStep;

/**
 * Frise d'un sinistre (complément « Évolutions du parc », lot C1, vidéo 3) : Déclaré, Expertisé,
 * Indemnisé, Clos. Lue dans les statuts existants (D76), sans statut nouveau :
 *
 * - Déclaré : date de la déclaration ;
 * - Expertisé, Indemnisé : date du passage au statut, lue dans le journal d'audit ; sans entrée
 *   (journal purgé, Q77), l'étape reste faite, sans date ;
 * - Clos : date de clôture ;
 * - un sinistre clos sans expertise ou sans indemnité marque l'étape « sans objet ».
 */
final class IncidentProgress
{
    public function __construct(private readonly StatusChanges $changes) {}

    public function for(Incident $incident): Progress
    {
        $reached = $this->changes->firstReached($incident);
        $status = $incident->status;
        $closed = $status === IncidentStatus::Closed;

        $indemnified = $status === IncidentStatus::Indemnified
            || isset($reached[IncidentStatus::Indemnified->value])
            || ($closed && $incident->indemnified_amount !== null);
        $assessed = $indemnified
            || $status === IncidentStatus::Assessed
            || isset($reached[IncidentStatus::Assessed->value]);

        return new Progress([
            ProgressStep::done('Déclaré', $incident->created_at),
            match (true) {
                $assessed => ProgressStep::done('Expertisé', $reached[IncidentStatus::Assessed->value] ?? null),
                $closed => ProgressStep::skipped('Expertisé'),
                default => ProgressStep::todo('Expertisé'),
            },
            match (true) {
                $indemnified => ProgressStep::done('Indemnisé', $reached[IncidentStatus::Indemnified->value] ?? null),
                $closed => ProgressStep::skipped('Indemnisé'),
                default => ProgressStep::todo('Indemnisé'),
            },
            $closed ? ProgressStep::done('Clos', $incident->closed_at) : ProgressStep::todo('Clos'),
        ]);
    }
}
