<?php

declare(strict_types=1);

namespace App\Domain\Billing\ElectronicInvoicing;

use App\Enums\ElectronicInvoiceStatus;

/**
 * Réponse d'un opérateur à une transmission (E13) : statut, référence unique attribuée,
 * motif de rejet, fichiers échangés (chemins privés, archivés tels quels).
 */
final readonly class SubmissionResult
{
    public function __construct(
        public ElectronicInvoiceStatus $status,
        public ?string $externalReference = null,
        public ?string $rejectionReason = null,
        public ?string $requestFilePath = null,
        public ?string $responseFilePath = null,
    ) {}
}
