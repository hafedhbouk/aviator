<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Models\Transfer;
use App\Models\TransferSignature;
use App\Support\Files\PrivateFiles;
use Illuminate\Support\Facades\Gate;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

/**
 * Signature d'un transfert (C5c), servie depuis le disque privé après la policy du transfert
 * (agences de départ et d'arrivée, siège). Désignée par la signature ; hors de portée : 404.
 */
class TransferSignatureController extends Controller
{
    public function __invoke(int $signature): BinaryFileResponse
    {
        $record = TransferSignature::query()->find($signature);
        $transfer = $record === null ? null : Transfer::query()->find($record->transfer_id);

        abort_if($record === null || $record->path === null || $transfer === null || Gate::denies('view', $transfer), 404);

        return PrivateFiles::response($record->path, "Transfert {$transfer->number} - signature {$record->id}");
    }
}
