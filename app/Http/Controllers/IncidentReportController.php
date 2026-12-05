<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Models\Incident;
use App\Support\Files\PrivateFiles;
use Illuminate\Support\Facades\Gate;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

/**
 * Constat d'un sinistre (G-06), servi depuis le disque privé après la policy du sinistre
 * (portée de l'agence, RG-13). Désigné par le sinistre, jamais par un chemin ; un
 * sinistre hors de portée reçoit 404.
 */
class IncidentReportController extends Controller
{
    public function __invoke(int $incident): BinaryFileResponse
    {
        $record = Incident::query()->find($incident);

        abort_if($record === null || $record->report_file_path === null || Gate::denies('view', $record), 404);

        return PrivateFiles::response($record->report_file_path, "Constat {$record->number}");
    }
}
