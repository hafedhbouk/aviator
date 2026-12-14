<?php

declare(strict_types=1);

namespace App\Domain\CustomerPortal\Rentals;

use App\Domain\Pricing\PriceQuote;
use App\Enums\CustomerRequestType;
use App\Support\Money\Money;
use Carbon\CarbonImmutable;

/**
 * Modification d'une réservation à venir (L-11) : réservation actuelle, échéance du délai
 * en ligne, options proposées en ligne et aperçu du nouveau prix (devis du comptoir).
 * `direct` : enregistrée tout de suite ; sinon demande à l'agence. `pendingRequest` : demande
 * déjà ouverte (rien d'autre ne s'envoie).
 */
final readonly class ChangeForm
{
    /**
     * @param  list<array{code: string, label: string, per_day: bool, unit_amount: Money, selected: bool}>  $options
     * @param  array{depart: string, retour: string}  $values
     */
    public function __construct(
        public string $publicId,
        public string $number,
        public string $category,
        public CarbonImmutable $startsAt,
        public CarbonImmutable $endsAt,
        public Money $currentTotal,
        public CarbonImmutable $deadline,
        public bool $direct,
        public ?CustomerRequestType $pendingRequest,
        public array $options,
        public array $values,
        public ?PriceQuote $preview,
    ) {}
}
