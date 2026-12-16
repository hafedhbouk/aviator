<?php

declare(strict_types=1);

namespace App\Http\Controllers\Client;

use App\Domain\CustomerPortal\Billing\MyBilling;
use App\Domain\CustomerPortal\Rentals\RentalDocument;
use App\Support\Files\PrivateFiles;
use Illuminate\Contracts\View\View;
use Illuminate\Http\Response;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

/**
 * « Factures et cautions » (C-Factures, L-16, L-17) : factures émises en PDF, reçu de
 * caution, justificatif d'une retenue. Document d'un autre client, d'un compte non rattaché
 * ou adresse inconnue : 404, sans distinction (RG-19, scénario 18).
 */
class BillingController
{
    public function index(MyBilling $billing): View
    {
        return view('client.pages.invoices', ['overview' => $billing->overview()]);
    }

    public function invoice(string $invoice, MyBilling $billing): Response|BinaryFileResponse
    {
        return $this->send($billing->invoicePdf($invoice));
    }

    public function depositReceipt(string $rental, MyBilling $billing): Response|BinaryFileResponse
    {
        return $this->send($billing->depositReceipt($rental));
    }

    public function retentionFile(string $rental, string $movement, MyBilling $billing): Response|BinaryFileResponse
    {
        return $this->send(ctype_digit($movement) ? $billing->retentionFile($rental, (int) $movement) : null);
    }

    private function send(?RentalDocument $document): Response|BinaryFileResponse
    {
        abort_if($document === null, 404);

        if ($document->path !== null) {
            return PrivateFiles::response($document->path, $document->filename);
        }

        return new Response((string) $document->bytes, 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'attachment; filename="'.$document->filename.'.pdf"',
            'Cache-Control' => 'private, no-store, max-age=0',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }
}
