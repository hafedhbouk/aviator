<?php

declare(strict_types=1);

namespace App\Http\Client;

use App\Domain\CustomerPortal\Pages\PublicAgency;

/**
 * Données structurées schema.org des pages du site public (lot S6) : mêmes informations que la
 * page, jamais plus. Aucun prix : ceux des grilles sont hors taxes et indicatifs.
 */
final class StructuredData
{
    public const BRAND = 'Aviator Rent Car';

    /**
     * @return array<string, mixed>
     */
    public static function organization(): array
    {
        return [
            '@context' => 'https://schema.org', '@type' => 'Organization',
            'name' => self::BRAND, 'url' => route('client.home'), 'logo' => asset('images/pwa/icon-512.png'),
        ];
    }

    /**
     * Agence de location, avec ses lieux et leurs horaires (A-02) s'ils sont saisis.
     *
     * @return array<string, mixed>
     */
    public static function agency(PublicAgency $agency): array
    {
        return array_filter([
            '@context' => 'https://schema.org', '@type' => 'AutoRental',
            'name' => self::BRAND.' '.$agency->city,
            'url' => route('client.agency', ['code' => $agency->code]),
            'image' => asset('images/pwa/icon-512.png'),
            'telephone' => $agency->phone,
            'email' => $agency->email,
            'address' => self::address($agency->address, $agency->city),
            'location' => array_map(fn (array $location): array => array_filter([
                '@type' => 'Place',
                'name' => $location['name'],
                'address' => $location['address'] === null ? null : self::address($location['address'], null),
                'openingHoursSpecification' => self::hours($location['opening']),
            ]), $agency->locations),
        ]);
    }

    /**
     * @return array<string, string>
     */
    private static function address(?string $street, ?string $city): array
    {
        return array_filter(['@type' => 'PostalAddress', 'streetAddress' => $street, 'addressLocality' => $city, 'addressCountry' => 'TN']);
    }

    /**
     * @param  array<string, list<array{open: string, close: string}>>|null  $days
     * @return list<array<string, string>>
     */
    private static function hours(?array $days): array
    {
        $hours = [];

        foreach ($days ?? [] as $day => $ranges) {
            foreach ($ranges as $range) {
                $hours[] = ['@type' => 'OpeningHoursSpecification', 'dayOfWeek' => 'https://schema.org/'.ucfirst($day), 'opens' => $range['open'], 'closes' => $range['close']];
            }
        }

        return $hours;
    }
}
