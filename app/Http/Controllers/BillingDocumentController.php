<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Domain\Billing\Documents\InvoiceDocuments;
use App\Domain\Billing\Documents\ReceiptDocuments;
use App\Enums\InvoiceStatus;
use App\Models\Deposit;
use App\Models\DepositMovement;
use App\Models\Invoice;
use App\Models\Payment;
use App\Support\Files\PrivateFiles;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Gate;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

/**
 * Documents de facturation en PDF (E-10, F-03), après la policy du document (agence,
 * RG-13) ; hors de portée : 404. Une facture ou un avoir émis est servi depuis son
 * exemplaire figé (empreinte SHA-256) ; validé, il est généré depuis la facture
 * enregistrée ; un brouillon n'a pas de PDF. Reçus générés à la demande.
 */
class BillingDocumentController extends Controller
{
    public function __construct(
        private readonly InvoiceDocuments $invoices,
        private readonly ReceiptDocuments $receipts,
    ) {}

    public function invoice(int $invoice): Response|BinaryFileResponse
    {
        $record = Invoice::query()->find($invoice);

        abort_if($record === null || Gate::denies('view', $record) || $record->status === InvoiceStatus::Draft, 404);

        $name = str_replace('/', '-', (string) $record->number);

        if ($record->issued_pdf_path !== null) {
            return PrivateFiles::response($record->issued_pdf_path, $name);
        }

        return $this->pdf($this->invoices->invoicePdf($record), $name);
    }

    public function deposit(int $deposit): Response
    {
        $record = Deposit::query()->find($deposit);

        abort_if($record === null || Gate::denies('view', $record), 404);

        return $this->pdf($this->receipts->depositPdf($record), $record->receipt_number);
    }

    public function depositRefund(int $movement): Response
    {
        $record = DepositMovement::query()->where('type', DepositMovement::REFUND)->find($movement);
        $deposit = $record === null ? null : Deposit::query()->find($record->deposit_id);

        abort_if($record === null || $deposit === null || Gate::denies('view', $deposit), 404);

        return $this->pdf($this->receipts->refundPdf($record), (string) $record->receipt_number);
    }

    public function payment(int $payment): Response
    {
        $record = Payment::query()->find($payment);

        abort_if($record === null || Gate::denies('view', $record), 404);

        return $this->pdf($this->receipts->paymentPdf($record), "encaissement-{$record->id}");
    }

    private function pdf(string $bytes, string $name): Response
    {
        return new Response($bytes, 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'attachment; filename="'.$name.'.pdf"',
            'Cache-Control' => 'private, no-store, max-age=0',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }
}
