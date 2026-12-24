<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Models\Fine;
use App\Support\Files\PrivateFiles;
use Illuminate\Support\Facades\Gate;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

/**
 * Avis de contravention scanné (lot E6), servi depuis le disque privé après la policy de
 * l'amende (portée de l'agence, RG-13). Désigné par l'amende, jamais par un chemin ; une
 * amende hors de portée reçoit 404.
 */
class FineFileController extends Controller
{
    public function __invoke(int $fine): BinaryFileResponse
    {
        $record = Fine::query()->find($fine);

        abort_if($record === null || $record->file_path === null || Gate::denies('view', $record), 404);

        return PrivateFiles::response($record->file_path, "Avis {$record->number}");
    }
}
