<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Models\Incident;
use App\Models\IncidentStep;
use App\Support\Files\PrivateFiles;
use Illuminate\Support\Facades\Gate;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

/**
 * Pièce d'une étape du journal d'un sinistre (lot E5, D142), servie depuis le disque privé
 * après la policy du sinistre (portée de l'agence, RG-13). Désignée par l'étape, jamais par
 * un chemin ; une étape hors de portée reçoit 404.
 */
class IncidentStepFileController extends Controller
{
    public function __invoke(int $step): BinaryFileResponse
    {
        $record = IncidentStep::query()->find($step);
        $incident = $record === null ? null : Incident::query()->find($record->incident_id);

        abort_if($record === null || $record->file_path === null || $incident === null || Gate::denies('view', $incident), 404);

        return PrivateFiles::response($record->file_path, "Sinistre {$incident->number} - {$record->kind->label()}");
    }
}
