<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Models\ExportFile;
use App\Models\User;
use App\Support\Files\PrivateFiles;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Téléchargement d'un journal comptable (D75) : lien signé à durée courte, policy
 * `download` de l'export (admin et super admin), chaque téléchargement journalisé (mois,
 * journal, agence, version, empreinte). Désigné par l'identifiant du fichier, jamais par un
 * chemin ; un fichier hors de portée reçoit 404.
 */
class ExportFileController extends Controller
{
    private const CONTENT_TYPES = [
        'xlsx' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
        'csv' => 'text/csv; charset=UTF-8',
    ];

    public function __invoke(Request $request, int $file): StreamedResponse
    {
        $record = ExportFile::query()->with('period')->find($file);

        abort_if($record === null || Gate::denies('download', $record), 404);

        $disk = Storage::disk(PrivateFiles::DISK);
        abort_unless($disk->exists($record->path), 404);

        /** @var User $actor */
        $actor = $request->user();

        activity('audit')
            ->causedBy($actor)
            ->performedOn($record)
            ->event('export_downloaded')
            ->withProperties([
                'month' => $record->period->month->format('Y-m'),
                'journal' => $record->journal->value,
                'agency_id' => $record->agency_id,
                'format' => $record->format->value,
                'version' => $record->version,
                'sha256' => $record->sha256,
            ])
            ->log('Journal comptable téléchargé');

        return $disk->download($record->path, basename($record->path), [
            'Content-Type' => self::CONTENT_TYPES[$record->format->value],
            'Cache-Control' => 'private, no-store, max-age=0',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }
}
