<?php

declare(strict_types=1);

namespace App\Domain\Transfers;

use App\Enums\ApprovalStatus;
use App\Enums\TransferStatus;
use App\Models\ApprovalRequest;
use App\Models\Transfer;

/**
 * Décision du super admin sur une demande de transfert (lot E7, Q138), appliquée dans la
 * transaction de la décision (ApprovalEffects::withinDecision) : approuvée, le transfert est
 * « Accordé » ; refusée, « Refusé ». Un transfert qui n'attend plus d'accord (annulé
 * entre-temps) n'est pas modifié.
 */
final class TransferDecision
{
    public function apply(ApprovalRequest $request): void
    {
        $transfer = Transfer::query()->lockForUpdate()->find($request->subject_id);

        if ($transfer === null || $transfer->status !== TransferStatus::Requested || $transfer->approval_request_id !== $request->id) {
            return;
        }

        $transfer->forceFill([
            'status' => $request->status === ApprovalStatus::Approved ? TransferStatus::Approved : TransferStatus::Refused,
        ])->save();
    }
}
