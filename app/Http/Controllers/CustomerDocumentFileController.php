<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Domain\Crm\CustomerDocumentBoard;
use App\Models\User;
use App\Support\Files\PrivateFiles;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

/**
 * Pièce envoyée par un client depuis l'espace en ligne (L-04, D118), servie depuis le disque
 * privé à qui peut ouvrir la fiche du client (CustomerRecordAccess). Désignée par son ULID,
 * jamais par un chemin ; hors de portée : 404.
 */
class CustomerDocumentFileController extends Controller
{
    public function __invoke(string $document, CustomerDocumentBoard $board): BinaryFileResponse
    {
        $user = auth()->user();
        $record = $user instanceof User ? $board->find($user, $document) : null;
        abort_if($record === null, 404);

        return PrivateFiles::response($record->file_path, $record->type->label().' '.$record->customer->displayName());
    }
}
