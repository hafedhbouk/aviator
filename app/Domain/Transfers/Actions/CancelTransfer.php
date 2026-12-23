<?php

declare(strict_types=1);

namespace App\Domain\Transfers\Actions;

use App\Domain\Approvals\Actions\CancelPendingApprovals;
use App\Domain\Transfers\Exceptions\TransferException;
use App\Enums\ApprovalType;
use App\Enums\TransferStatus;
use App\Models\Transfer;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Annulation d'un transfert avant le départ (lot E7), par l'agence demandeuse ou le siège,
 * motif obligatoire. Une demande d'approbation encore en attente est annulée avec lui.
 */
final class CancelTransfer
{
    public const MIN_REASON_LENGTH = 5;

    public function __construct(private readonly CancelPendingApprovals $approvals) {}

    public function handle(Transfer $transfer, string $reason, User $actor): Transfer
    {
        $reason = trim($reason);

        if (mb_strlen($reason) < self::MIN_REASON_LENGTH) {
            throw ValidationException::withMessages(['reason' => 'Motif obligatoire ('.self::MIN_REASON_LENGTH.' caractères au moins).']);
        }

        return DB::transaction(function () use ($transfer, $reason, $actor): Transfer {
            $locked = Transfer::query()->lockForUpdate()->findOrFail($transfer->id);

            if (! $actor->can('cancel', $locked)) {
                throw in_array($locked->status, [TransferStatus::Requested, TransferStatus::Approved], true)
                    ? TransferException::notAllowed('annulation du transfert')
                    : TransferException::invalidStatus($locked->status->label(), 'annulé');
            }

            $this->approvals->handle($locked, ApprovalType::Transfer, 'Transfert annulé : '.$reason);

            $locked->forceFill([
                'status' => TransferStatus::Cancelled,
                'cancellation_reason' => $reason,
                'cancelled_at' => CarbonImmutable::now(),
            ])->save();

            return $locked;
        });
    }
}
