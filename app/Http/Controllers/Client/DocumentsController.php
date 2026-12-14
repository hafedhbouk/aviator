<?php

declare(strict_types=1);

namespace App\Http\Controllers\Client;

use App\Domain\CustomerPortal\CustomerPortal;
use App\Domain\CustomerPortal\Profile\MyDocuments;
use App\Enums\CustomerDocumentSlot;
use App\Support\Files\PrivateFiles;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

/**
 * C-Compte, « Mes documents » (L-04, D118) : envoi du permis ou d'une pièce d'identité, et
 * fichier envoyé, par l'ULID de la pièce. Compte sans fiche, emplacement inconnu, pièce d'un
 * autre client : 404, sans distinction (RG-19). Règles : MyDocuments.
 */
class DocumentsController
{
    public function edit(string $slot, CustomerPortal $portal, MyDocuments $documents): View
    {
        $place = $this->slot($slot, $portal, $documents);

        return view('client.pages.document-form', ['card' => $documents->card($place)]);
    }

    public function store(string $slot, Request $request, CustomerPortal $portal, MyDocuments $documents): RedirectResponse
    {
        $place = $this->slot($slot, $portal, $documents);
        $file = $request->file(MyDocuments::FIELD_FILE);
        $bytes = $file instanceof UploadedFile && $file->isValid() ? $file->get() : null;

        $documents->send($portal->account() ?? abort(404), $place, $request->string(MyDocuments::FIELD_TYPE)->toString(), $bytes === false ? null : $bytes);

        return redirect()->route('client.account')->with('status', 'Pièce envoyée. L\'agence la vérifie avant votre départ.');
    }

    public function file(string $document, MyDocuments $documents): BinaryFileResponse
    {
        $file = $documents->file($document);
        abort_if($file === null || $file->path === null, 404);

        return PrivateFiles::response($file->path, $file->filename);
    }

    private function slot(string $slot, CustomerPortal $portal, MyDocuments $documents): CustomerDocumentSlot
    {
        $account = $portal->account();
        $place = CustomerDocumentSlot::tryFrom($slot);
        abort_if($account === null || $place === null || ! $documents->canSend($account), 404);

        return $place;
    }
}
