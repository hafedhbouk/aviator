<?php

declare(strict_types=1);

namespace App\Domain\Crm\Actions;

use App\Domain\Availability\Actions\CloseReservation;
use App\Domain\Crm\CustomerRecordAccess;
use App\Domain\Crm\Exceptions\CrmException;
use App\Enums\CustomerDocumentStatus;
use App\Models\CustomerAccount;
use App\Models\CustomerDocument;
use App\Models\User;
use App\Notifications\Client\CustomerDocumentNotification;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Décision de l'agence sur une pièce envoyée en ligne (L-04, D118).
 *
 * - Vérifier : l'agent compare la photo à l'original ou au client ; date de fin de validité
 *   facultative (une carte d'identité tunisienne n'en a pas), jamais passée. La pièce
 *   paraît alors sur la fiche ; rien n'est recopié dans les champs de la fiche.
 * - Refuser : motif obligatoire, **communiqué au client** pour qu'il renvoie une pièce
 *   lisible (photo floue, pièce coupée, expirée).
 * Droits : quiconque peut ouvrir la fiche (CustomerRecordAccess) ; sinon refus.
 * Client prévenu par un texte générique (RG-20).
 */
final class ReviewCustomerDocument
{
    public const REASON_MAX = 500;

    public function __construct(private readonly CustomerRecordAccess $access) {}

    public function verify(CustomerDocument $document, ?string $validUntil, User $actor): CustomerDocument
    {
        $this->authorize($document, $actor);
        $until = $this->validUntil($validUntil);

        $verified = DB::transaction(function () use ($document, $until, $actor): CustomerDocument {
            $locked = $this->lockSent($document);
            $locked->forceFill([
                'status' => CustomerDocumentStatus::Verified,
                'valid_until' => $until,
                'verified_by' => $actor->id,
                'verified_at' => CarbonImmutable::now(),
            ])->save();

            return $locked;
        });

        $this->notify($verified, CustomerDocumentNotification::VERIFIED);

        return $verified;
    }

    public function reject(CustomerDocument $document, string $reason, User $actor): CustomerDocument
    {
        $this->authorize($document, $actor);
        $reason = trim($reason);

        if (mb_strlen($reason) < CloseReservation::MIN_REASON_LENGTH || mb_strlen($reason) > self::REASON_MAX) {
            throw ValidationException::withMessages(['reason' => 'Indiquez au client le motif du refus ('.CloseReservation::MIN_REASON_LENGTH.' à '.self::REASON_MAX.' caractères).']);
        }

        $rejected = DB::transaction(function () use ($document, $reason, $actor): CustomerDocument {
            $locked = $this->lockSent($document);
            $locked->forceFill([
                'status' => CustomerDocumentStatus::Rejected,
                'rejection_reason' => $reason,
                'verified_by' => $actor->id,
                'verified_at' => CarbonImmutable::now(),
            ])->save();

            return $locked;
        });

        $this->notify($rejected, CustomerDocumentNotification::REJECTED);

        return $rejected;
    }

    private function validUntil(?string $value): ?CarbonImmutable
    {
        $value = trim((string) $value);

        if ($value === '') {
            return null;
        }

        $date = CarbonImmutable::createFromFormat('!Y-m-d', $value, (string) config('app.timezone'));
        $today = CarbonImmutable::now((string) config('app.timezone'))->startOfDay();

        if (! $date instanceof CarbonImmutable || $date->format('Y-m-d') !== $value) {
            throw ValidationException::withMessages(['valid_until' => 'Date de fin de validité invalide.']);
        }

        if ($date->lessThan($today)) {
            throw ValidationException::withMessages(['valid_until' => 'Pièce expirée : refusez-la en indiquant le motif au client.']);
        }

        return $date;
    }

    private function authorize(CustomerDocument $document, User $actor): void
    {
        if (! $this->access->canOpen($actor, $document->customer)) {
            throw CrmException::notAllowed('cette pièce');
        }
    }

    private function lockSent(CustomerDocument $document): CustomerDocument
    {
        $locked = CustomerDocument::query()->lockForUpdate()->findOrFail($document->id);

        if ($locked->status !== CustomerDocumentStatus::Sent) {
            throw ValidationException::withMessages(['document' => 'Cette pièce a déjà été traitée, ou remplacée par le client.']);
        }

        return $locked;
    }

    private function notify(CustomerDocument $document, string $event): void
    {
        if ($document->customer_account_id !== null) {
            CustomerAccount::query()->find($document->customer_account_id)?->notify(new CustomerDocumentNotification($event));
        }
    }
}
