<?php

declare(strict_types=1);

namespace App\Domain\CustomerPortal\Booking;

use App\Domain\CustomerPortal\Catalogue\CatalogueAgency;
use App\Support\Money\Money;
use Carbon\CarbonImmutable;

/**
 * Résultat d'une réservation en ligne, pour l'écran de fin : issue, agence (téléphone
 * pour « Contactez l'agence ») et, si la réservation existe, son récapitulatif. Aucun
 * motif de refus : l'issue « Contactez l'agence » ne dit jamais pourquoi (D115).
 * Forme tableau pour la session (sérialisation JSON, config/session.php).
 */
final readonly class BookingResult
{
    public function __construct(
        public BookingOutcome $outcome,
        public CatalogueAgency $agency,
        public ?string $number = null,
        public ?string $categoryName = null,
        public ?CarbonImmutable $startsAt = null,
        public ?CarbonImmutable $endsAt = null,
        public ?Money $amountDue = null,
        public ?Money $deposit = null,
        public ?CarbonImmutable $expiresAt = null,
    ) {}

    /**
     * @return array<string, string|null>
     */
    public function toArray(): array
    {
        return [
            'outcome' => $this->outcome->value,
            'agency_code' => $this->agency->code,
            'agency_name' => $this->agency->name,
            'agency_city' => $this->agency->city,
            'agency_phone' => $this->agency->phone,
            'number' => $this->number,
            'category' => $this->categoryName,
            'starts_at' => $this->startsAt?->toIso8601String(),
            'ends_at' => $this->endsAt?->toIso8601String(),
            'amount_due' => $this->amountDue?->toDecimalString(),
            'deposit' => $this->deposit?->toDecimalString(),
            'expires_at' => $this->expiresAt?->toIso8601String(),
        ];
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public static function fromArray(array $data): ?self
    {
        $outcome = BookingOutcome::tryFrom(is_string($data['outcome'] ?? null) ? $data['outcome'] : '');

        if ($outcome === null || ! is_string($data['agency_code'] ?? null)) {
            return null;
        }

        $text = fn (string $key): ?string => is_string($data[$key] ?? null) ? $data[$key] : null;
        $date = fn (string $key): ?CarbonImmutable => $text($key) === null ? null : CarbonImmutable::parse($text($key));
        $money = fn (string $key): ?Money => $text($key) === null ? null : Money::of($text($key));

        return new self(
            outcome: $outcome,
            agency: new CatalogueAgency($data['agency_code'], (string) $text('agency_name'), (string) $text('agency_city'), $text('agency_phone')),
            number: $text('number'),
            categoryName: $text('category'),
            startsAt: $date('starts_at'),
            endsAt: $date('ends_at'),
            amountDue: $money('amount_due'),
            deposit: $money('deposit'),
            expiresAt: $date('expires_at'),
        );
    }
}
