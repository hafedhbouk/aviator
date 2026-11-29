<?php

declare(strict_types=1);

namespace App\Domain\Billing\ElectronicInvoicing;

use App\Domain\Billing\Exceptions\InvoiceValidationException;
use App\Enums\ElectronicInvoiceStatus;
use App\Enums\InvoiceStatus;
use App\Models\ElectronicInvoiceSubmission;
use App\Models\Invoice;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * Transmission d'une facture émise au fournisseur configuré (E13). Avec le fournisseur
 * par défaut (désactivé), **rien n'est transmis ni enregistré** : refus explicite, aucun
 * envoi, statut « non transmise ». Le connecteur TTN, une fois livré, passera par ici :
 * envoi tracé, référence unique et statut reportés sur la facture.
 */
final class SubmitElectronicInvoice
{
    public function __construct(private readonly ElectronicInvoicingProvider $provider) {}

    public function handle(Invoice $invoice, User $actor): ElectronicInvoiceSubmission
    {
        if (! $actor->can('view', $invoice)) {
            throw InvoiceValidationException::notAllowed();
        }

        if (! $this->provider->isEnabled()) {
            throw ElectronicInvoicingDisabled::make();
        }

        if ($invoice->status !== InvoiceStatus::Issued && $invoice->status !== InvoiceStatus::Credited) {
            throw InvoiceValidationException::invalidStatus($invoice->status->label(), 'la transmission électronique');
        }

        $attemptedAt = CarbonImmutable::now();
        $result = $this->provider->submit($invoice);

        return DB::transaction(function () use ($invoice, $actor, $attemptedAt, $result): ElectronicInvoiceSubmission {
            $locked = Invoice::query()->withoutGlobalScopes()->lockForUpdate()->findOrFail($invoice->id);

            $submission = ElectronicInvoiceSubmission::query()->create([
                'invoice_id' => $locked->id,
                'provider' => $this->provider->key(),
                'status' => $result->status,
                'external_reference' => $result->externalReference,
                'request_file_path' => $result->requestFilePath,
                'response_file_path' => $result->responseFilePath,
                'rejection_reason' => $result->rejectionReason,
                'attempted_at' => $attemptedAt,
                'responded_at' => $result->status === ElectronicInvoiceStatus::Pending ? null : CarbonImmutable::now(),
                'created_by' => $actor->id,
            ]);

            $locked->forceFill([
                'electronic_status' => $result->status,
                'electronic_reference' => $result->externalReference ?? $locked->electronic_reference,
                'electronic_acknowledged_at' => $result->status === ElectronicInvoiceStatus::Accepted ? CarbonImmutable::now() : $locked->electronic_acknowledged_at,
            ])->save();

            return $submission;
        });
    }
}
