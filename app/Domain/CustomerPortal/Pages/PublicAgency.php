<?php

declare(strict_types=1);

namespace App\Domain\CustomerPortal\Pages;

/**
 * Agence affichée sur « Agences et horaires » et « Contact » (L-23) : coordonnées saisies au
 * paramétrage (A-02), lieux actifs et leurs horaires.
 */
final readonly class PublicAgency
{
    /**
     * @param  list<array{name: string, address: ?string, pickup: bool, return: bool, hours: list<string>, opening: array<string, list<array{open: string, close: string}>>|null}>  $locations
     */
    public function __construct(
        public string $code,
        public string $name,
        public string $city,
        public ?string $address,
        public ?string $phone,
        public ?string $phoneHref,
        public ?string $email,
        public array $locations,
    ) {}

    /** Ancre de l'agence sur la page « Agences et horaires ». */
    public function anchor(): string
    {
        return self::anchorFor($this->code);
    }

    public static function anchorFor(string $code): string
    {
        return 'agence-'.strtolower($code);
    }
}
