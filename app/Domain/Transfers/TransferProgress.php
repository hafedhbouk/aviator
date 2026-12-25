<?php

declare(strict_types=1);

namespace App\Domain\Transfers;

use App\Enums\TransferStatus;
use App\Models\Transfer;
use App\Support\Audit\StatusChanges;
use App\Support\Ui\Progress;
use App\Support\Ui\ProgressStep;

/**
 * Frise d'un transfert entre agences (complément « Évolutions du parc », lot C1, vidéo 5) :
 * Demandé, Accordé, Parti, Réceptionné. L'arrivée et la réception sont une seule action
 * (ReceiveTransfer) : une seule étape. Lue dans les états et les dates du transfert (lot E7) :
 *
 * - Accordé : date de la décision du super admin (demande d'approbation), à défaut du passage
 *   au statut dans le journal d'audit ;
 * - transfert refusé ou annulé : la frise s'arrête aux étapes franchies et se termine par
 *   l'état final, avec sa date.
 */
final class TransferProgress
{
    public function __construct(private readonly StatusChanges $changes) {}

    public function for(Transfer $transfer): Progress
    {
        $status = $transfer->status;
        $reached = $this->changes->firstReached($transfer);
        $decidedAt = $transfer->approvalRequest?->decided_at;

        $approved = in_array($status, [TransferStatus::Approved, TransferStatus::InTransit, TransferStatus::Received], true)
            || isset($reached[TransferStatus::Approved->value]);

        $steps = [
            ProgressStep::done('Demandé', $transfer->created_at),
            $approved
                ? ProgressStep::done('Accordé', $decidedAt ?? $reached[TransferStatus::Approved->value] ?? null)
                : ProgressStep::todo('Accordé'),
            $transfer->departed_at !== null ? ProgressStep::done('Parti', $transfer->departed_at) : ProgressStep::todo('Parti'),
            $transfer->arrived_at !== null ? ProgressStep::done('Réceptionné', $transfer->arrived_at) : ProgressStep::todo('Réceptionné'),
        ];

        return match ($status) {
            TransferStatus::Refused => new Progress($steps, $status, $decidedAt ?? $reached[TransferStatus::Refused->value] ?? null),
            TransferStatus::Cancelled => new Progress($steps, $status, $transfer->cancelled_at),
            default => new Progress($steps),
        };
    }
}
