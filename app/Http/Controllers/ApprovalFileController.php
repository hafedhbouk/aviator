<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Models\ApprovalRequest;
use App\Models\Deposit;
use App\Support\Files\PrivateFiles;
use Illuminate\Support\Facades\Gate;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

/**
 * Justificatif d'une demande de retenue (F-04, D21), servi depuis le disque privé : au
 * super admin par la policy des demandes, à l'agence par la policy de la caution
 * (portée par agence, RG-13). Désigné par la demande, jamais par un chemin ; hors de
 * portée ou sans justificatif : 404 (C37).
 */
class ApprovalFileController extends Controller
{
    public function __invoke(int $approval): BinaryFileResponse
    {
        $request = ApprovalRequest::query()->withoutGlobalScopes()->find($approval);
        $path = $request?->payload['file_path'] ?? null;

        abort_if($request === null || ! is_string($path) || $path === '', 404);

        // Lecture avec la portée par agence : une caution d'une autre agence est introuvable.
        $deposit = $request->subject_type === (new Deposit)->getMorphClass()
            ? Deposit::query()->find($request->subject_id) : null;

        abort_if(Gate::denies('view', $request) && ($deposit === null || Gate::denies('view', $deposit)), 404);

        return PrivateFiles::response($path, "Justificatif de la demande {$request->id}");
    }
}
