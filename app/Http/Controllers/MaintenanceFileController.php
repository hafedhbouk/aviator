<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Models\MaintenanceOrder;
use App\Support\Files\PrivateFiles;
use Illuminate\Support\Facades\Gate;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

/**
 * Justificatif d'une intervention (devis ou facture du fournisseur, G-02), servi depuis le
 * disque privé après la policy de l'ordre (portée de l'agence, RG-13). Désigné par l'ordre,
 * jamais par un chemin ; un ordre hors de portée reçoit 404.
 */
class MaintenanceFileController extends Controller
{
    public function __invoke(int $order): BinaryFileResponse
    {
        $record = MaintenanceOrder::query()->find($order);

        abort_if($record === null || $record->file_path === null || Gate::denies('view', $record), 404);

        return PrivateFiles::response($record->file_path, "Justificatif {$record->number}");
    }
}
