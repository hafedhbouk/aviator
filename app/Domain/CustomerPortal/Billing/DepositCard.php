<?php

declare(strict_types=1);

namespace App\Domain\CustomerPortal\Billing;

use App\Support\Money\Money;
use App\Support\Ui\PresentsStatus;

/**
 * Une caution du client (C-Factures, L-17) : montant, mode, contrat, statut, chronologie
 * (versée, location, restitution) et retenues avec leur motif et leur justificatif.
 * `publicId` : ULID du contrat (une caution par contrat), adresse du reçu et des justificatifs.
 */
final readonly class DepositCard
{
    /**
     * @param  list<array{title: string, meta: string, state: string}>  $timeline
     * @param  list<array{id: int, amount: Money, reason: string, date: string, hasFile: bool}>  $retentions
     */
    public function __construct(
        public string $publicId,
        public Money $amount,
        public string $method,
        public string $contractNumber,
        public string $vehicle,
        public PresentsStatus $status,
        public array $timeline,
        public array $retentions,
    ) {}
}
