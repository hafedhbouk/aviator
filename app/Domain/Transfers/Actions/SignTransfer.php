<?php

declare(strict_types=1);

namespace App\Domain\Transfers\Actions;

use App\Domain\Transfers\Exceptions\TransferException;
use App\Domain\Transfers\TransferSignatures;
use App\Models\Transfer;
use App\Models\TransferSignature;
use App\Models\User;
use App\Support\Files\ImageReencoder;
use App\Support\Files\PrivateFiles;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Throwable;

/**
 * Signe une case d'un transfert, ou note pourquoi elle reste vide (complément « Évolutions du
 * parc », C5c, Q151, Q152). Pendant le trajet seulement, par l'agence de l'étape ou le siège
 * (TransferSignatures::canRecord). L'agent signe sous son nom ; le convoyeur sous le nom saisi,
 * celui du transfert par défaut (prestataire sans compte, TODO(Q151)). Une nouvelle signature
 * remplace la précédente et efface le motif ; image réencodée (PNG) sur le disque privé.
 */
final class SignTransfer
{
    public const MAX_SIGNATURE_BYTES = 1024 * 1024;

    public function __construct(private readonly ImageReencoder $images) {}

    /**
     * @param  string  $dataUrl  « data:image/png;base64,… » produit par le champ de signature
     */
    public function sign(Transfer $transfer, string $stage, string $role, string $dataUrl, User $actor, ?string $signerName = null): TransferSignature
    {
        $this->assertSlot($transfer, $stage, $role, $actor);
        $name = $this->signerName($transfer, $role, $actor, $signerName);

        if (preg_match('#^data:image/png;base64,([A-Za-z0-9+/=]+)$#', trim($dataUrl), $matches) !== 1) {
            throw TransferException::signatureUnreadable();
        }

        $bytes = base64_decode($matches[1], true);

        if ($bytes === false || strlen($bytes) > self::MAX_SIGNATURE_BYTES) {
            throw TransferException::signatureUnreadable();
        }

        $image = $this->images->signature($bytes);
        $disk = Storage::disk(PrivateFiles::DISK);
        $path = "transfers/{$transfer->id}/signature-{$stage}-{$role}-".Str::uuid()->toString().'.png';
        $disk->put($path, $image['bytes']);

        $previous = null;

        try {
            $signature = DB::transaction(function () use ($transfer, $stage, $role, $name, $path, $image, $actor, &$previous): TransferSignature {
                $signature = $this->slot($transfer, $stage, $role, $actor);
                $previous = $signature->path;
                $signature->fill([
                    'signer_name' => $name,
                    'path' => $path,
                    'sha256' => hash('sha256', $image['bytes']),
                    'missing_reason' => null,
                    'recorded_by' => $actor->id,
                ])->save();

                return $signature;
            });
        } catch (Throwable $exception) {
            // Transaction refusée (transfert reçu entre-temps, conflit) : l'image écrite avant
            // ne doit pas rester orpheline sur le disque privé.
            $disk->delete($path);

            throw $exception;
        }

        if ($previous !== null) {
            $disk->delete($previous);
        }

        return $signature;
    }

    /**
     * Case laissée vide : refus ou absence du signataire, motif obligatoire (Q152).
     */
    public function markMissing(Transfer $transfer, string $stage, string $role, string $reason, User $actor): TransferSignature
    {
        $this->assertSlot($transfer, $stage, $role, $actor);
        $reason = trim($reason);

        if (mb_strlen($reason) < CancelTransfer::MIN_REASON_LENGTH) {
            throw ValidationException::withMessages(['reason' => 'Motif obligatoire ('.CancelTransfer::MIN_REASON_LENGTH.' caractères au moins).']);
        }

        $previous = null;
        $signature = DB::transaction(function () use ($transfer, $stage, $role, $reason, $actor, &$previous): TransferSignature {
            $signature = $this->slot($transfer, $stage, $role, $actor);
            $previous = $signature->path;
            $signature->fill([
                'signer_name' => $signature->signer_name ?? ($role === TransferSignature::DRIVER ? (string) $transfer->driver_name : $actor->name),
                'path' => null,
                'sha256' => null,
                'missing_reason' => mb_substr($reason, 0, 255),
                'recorded_by' => $actor->id,
            ])->save();

            return $signature;
        });

        if ($previous !== null) {
            Storage::disk(PrivateFiles::DISK)->delete($previous);
        }

        return $signature;
    }

    private function assertSlot(Transfer $transfer, string $stage, string $role, User $actor): void
    {
        $fresh = Transfer::query()->findOrFail($transfer->id);

        if (! in_array("{$stage}.{$role}", TransferSignatures::slots($fresh), true)) {
            throw TransferException::notAllowed('cette signature');
        }

        if (! TransferSignatures::canRecord($actor, $fresh, $stage)) {
            throw TransferException::notAllowed('les signatures de cette étape du transfert');
        }
    }

    private function signerName(Transfer $transfer, string $role, User $actor, ?string $signerName): string
    {
        if ($role === TransferSignature::AGENT) {
            return $actor->name;
        }

        $name = trim((string) ($signerName ?? $transfer->driver_name));

        if ($name === '') {
            throw TransferException::signerNameRequired();
        }

        return mb_substr($name, 0, 120);
    }

    /**
     * Case à écrire, sous verrou du transfert. Les droits sont revérifiés sur le transfert
     * verrouillé (comme RecordExpense avec acceptsCosts) : une signature envoyée au moment même de
     * la réception ne s'enregistre pas sur un transfert déjà reçu. Ce conflit, difficile à
     * reproduire en test, n'est pas couvert par un test dédié.
     */
    private function slot(Transfer $transfer, string $stage, string $role, User $actor): TransferSignature
    {
        $locked = Transfer::query()->lockForUpdate()->findOrFail($transfer->id);

        if (! TransferSignatures::canRecord($actor, $locked, $stage)) {
            throw TransferException::notAllowed('les signatures de cette étape du transfert');
        }

        return TransferSignature::query()->firstOrNew(['transfer_id' => $transfer->id, 'stage' => $stage, 'role' => $role]);
    }
}
