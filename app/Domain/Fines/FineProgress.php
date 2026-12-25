<?php

declare(strict_types=1);

namespace App\Domain\Fines;

use App\Enums\FineMatchState;
use App\Enums\FineStatus;
use App\Models\Fine;
use App\Support\Audit\StatusChanges;
use App\Support\Ui\Progress;
use App\Support\Ui\ProgressStep;

/**
 * Frise d'une amende (complément « Évolutions du parc », lot C1, vidéo 4) : Reçue, Contrat
 * retrouvé, Décision, Payée. Lue dans les états existants (lot E6), sans statut nouveau :
 *
 * - Contrat retrouvé : contrat rattaché (date du rattachement, à défaut de l'enregistrement) ;
 *   « à vérifier » tant qu'aucune décision n'est prise ; sans objet hors location ou quand la
 *   décision a été prise sans contrat ;
 * - Décision : conducteur désigné, à la charge d'Aviator ou contestée, avec son libellé et sa
 *   date ; une amende contestée reste à cette étape, en cours, jusqu'à la décision suivante ;
 * - Payée : seulement pour une amende à la charge d'Aviator ; sans objet si le conducteur est
 *   désigné ;
 * - amende annulée : la frise s'arrête aux étapes franchies et se termine par « Annulée ».
 */
final class FineProgress
{
    public function __construct(private readonly StatusChanges $changes) {}

    public function for(Fine $fine): Progress
    {
        $status = $fine->status;
        $decided = $status !== FineStatus::Pending;

        $steps = [
            ProgressStep::done('Reçue', $fine->created_at),
            match ($fine->match_state) {
                FineMatchState::Found => ProgressStep::done(
                    'Contrat retrouvé',
                    $this->changes->firstReached($fine, 'match_state')[FineMatchState::Found->value] ?? $fine->created_at,
                ),
                FineMatchState::ToCheck => $decided
                    ? ProgressStep::skipped('Contrat retrouvé', 'Non rattaché')
                    : ProgressStep::current('Contrat retrouvé', null, FineMatchState::ToCheck->label()),
                FineMatchState::OutOfRental => ProgressStep::skipped('Contrat retrouvé', FineMatchState::OutOfRental->label()),
            },
            match ($status) {
                FineStatus::Pending, FineStatus::Cancelled => ProgressStep::todo('Décision'),
                FineStatus::Contested => ProgressStep::current('Décision', $fine->decided_at, FineStatus::Contested->label()),
                FineStatus::Paid => ProgressStep::done('Décision', $fine->decided_at, FineStatus::ChargedToAviator->label()),
                default => ProgressStep::done('Décision', $fine->decided_at, $status->label()),
            },
            match ($status) {
                FineStatus::Paid => ProgressStep::done('Payée', $fine->paid_on),
                FineStatus::DriverDesignated => ProgressStep::skipped('Payée'),
                default => ProgressStep::todo('Payée'),
            },
        ];

        return $status === FineStatus::Cancelled
            ? new Progress($steps, FineStatus::Cancelled, $fine->decided_at)
            : new Progress($steps);
    }
}
