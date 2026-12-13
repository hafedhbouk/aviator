<?php

declare(strict_types=1);

namespace App\Domain\CustomerPortal\Billing;

use App\Support\Money\Money;
use App\Support\Ui\PresentsStatus;
use Carbon\CarbonImmutable;

/**
 * Une facture émise au client, ou la ligne « facture émise au retour » d'une location en
 * cours (C-Factures, L-16). `publicId` : ULID de la facture (null pour la ligne à venir).
 */
final readonly class InvoiceCard
{
    public function __construct(
        public string $title,
        public string $meta,
        public PresentsStatus $status,
        public ?Money $amount = null,
        public ?CarbonImmutable $issuedAt = null,
        public ?string $publicId = null,
    ) {}
}
