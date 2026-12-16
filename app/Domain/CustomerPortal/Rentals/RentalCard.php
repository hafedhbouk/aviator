<?php

declare(strict_types=1);

namespace App\Domain\CustomerPortal\Rentals;

use App\Domain\CustomerPortal\Catalogue\CatalogueAgency;
use App\Enums\CustomerRequestType;
use App\Support\Money\Money;
use App\Support\Ui\PresentsStatus;
use Carbon\CarbonImmutable;

/**
 * Une réservation ou une location du client (C-Locations, L-13, L-14), telle que l'espace
 * client l'affiche. Aucune donnée interne : ni identifiant, ni utilisateur, ni motif
 * d'annulation (D115). `publicId` : ULID du contrat, seule adresse de ses documents (D110).
 * Réservation à venir (L-11) : `changeId` (ULID de la réservation, adresse de sa modification
 * et de son annulation), `changeDeadline` (fin du délai en ligne, null s'il est passé),
 * `changeDirect` (modification enregistrée tout de suite), `pendingChange` (demande à
 * l'agence en cours). Location clôturée pas encore notée (L-19) : `canReview`.
 */
final readonly class RentalCard
{
    public function __construct(
        public string $number,
        public PresentsStatus $status,
        public string $vehicle,
        public ?string $plate,
        public string $illustration,
        public string $color,
        public ?string $photoUrl,
        public CatalogueAgency $agency,
        public CatalogueAgency $returnAgency,
        public CarbonImmutable $startsAt,
        public CarbonImmutable $endsAt,
        public ?string $publicId = null,
        public bool $hasContractPdf = false,
        public bool $hasDepartureInspection = false,
        public ?int $progressPercent = null,
        public ?string $returnNote = null,
        public ?Money $depositAmount = null,
        public ?CarbonImmutable $depositReceivedAt = null,
        public ?CarbonImmutable $expiresAt = null,
        public bool $canRequestExtension = false,
        public ?CarbonImmutable $pendingExtensionUntil = null,
        public ?string $changeId = null,
        public ?CarbonImmutable $changeDeadline = null,
        public bool $changeDirect = false,
        public ?CustomerRequestType $pendingChange = null,
        public bool $canReview = false,
    ) {}
}
