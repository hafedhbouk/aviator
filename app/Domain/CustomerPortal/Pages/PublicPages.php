<?php

declare(strict_types=1);

namespace App\Domain\CustomerPortal\Pages;

use App\Domain\Setup\OpeningHours;
use App\Models\Agency;
use App\Models\AgencyLocation;
use App\Models\Company;
use App\Settings\OnlineSettings;

/**
 * Pages publiques de l'espace client (L-23, D121, lot L16) : conditions de réservation en
 * ligne, politique de confidentialité, agences et horaires, contact.
 *
 * Conditions et confidentialité : affichées seulement une fois publiées par le super admin
 * (online.public_texts_published, Q23) ; avant, la page dit « Bientôt disponible ».
 * Agences et contact : données du paramétrage (agences actives, fiche société), sans carte
 * ni service étranger intégré (D123).
 */
final readonly class PublicPages
{
    public const TERMS = 'terms';

    public const PRIVACY = 'privacy';

    public function __construct(private OnlineSettings $settings) {}

    /**
     * Texte publié de la page, ou null s'il n'est pas publié ou pas saisi.
     */
    public function legalText(string $page): ?PublicText
    {
        if (! $this->settings->public_texts_published) {
            return null;
        }

        return PublicText::parse(match ($page) {
            self::TERMS => $this->settings->terms_text,
            self::PRIVACY => $this->settings->privacy_text,
            default => null,
        });
    }

    public function contactText(): ?PublicText
    {
        return PublicText::parse($this->settings->contact_text);
    }

    /**
     * Agences actives par nom, avec leurs lieux actifs et leurs horaires.
     *
     * @return list<PublicAgency>
     */
    public function agencies(): array
    {
        return Agency::query()
            ->where('is_active', true)
            ->with(['locations' => fn ($query) => $query->where('is_active', true)->orderBy('name')])
            ->orderBy('name')
            ->get()
            ->map(fn (Agency $agency): PublicAgency => new PublicAgency(
                code: $agency->code,
                name: $agency->name,
                city: $agency->city,
                address: $agency->address,
                phone: $agency->phone,
                phoneHref: self::phoneHref($agency->phone),
                email: $agency->email,
                locations: $agency->locations->map(fn (AgencyLocation $location): array => [
                    'name' => $location->name,
                    'address' => $location->address,
                    'pickup' => $location->is_pickup,
                    'return' => $location->is_return,
                    'hours' => self::hours($location->opening_hours),
                    'opening' => OpeningHours::fromInput($location->opening_hours)->toArray(),
                ])->values()->all(),
            ))
            ->values()
            ->all();
    }

    /**
     * Agence active de ce code (page de l'agence, lot S3).
     */
    public function agency(string $code): ?PublicAgency
    {
        foreach ($this->agencies() as $agency) {
            if ($agency->code === $code) {
                return $agency;
            }
        }

        return null;
    }

    /**
     * Coordonnées générales d'Aviator (fiche société, A-01) ; null tant qu'elle n'est pas saisie.
     *
     * @return array{name: string, address: ?string, phone: ?string, phone_href: ?string, email: ?string}|null
     */
    public function company(): ?array
    {
        $company = Company::current();

        if ($company === null) {
            return null;
        }

        return [
            'name' => $company->trade_name ?? $company->legal_name,
            'address' => collect([$company->address, $company->city])->filter()->implode(', ') ?: null,
            'phone' => $company->phone,
            'phone_href' => self::phoneHref($company->phone),
            'email' => $company->email,
        ];
    }

    /**
     * Lien « tel: » d'un numéro saisi (chiffres et « + » seulement).
     */
    public static function phoneHref(?string $phone): ?string
    {
        $digits = $phone === null ? '' : (string) preg_replace('/[^0-9+]/', '', $phone);

        return $digits === '' ? null : 'tel:'.$digits;
    }

    /**
     * Horaires lisibles, une ligne par groupe de jours ; liste vide s'ils ne sont pas saisis.
     *
     * @param  array<string, list<array{open: string, close: string}>>|null  $openingHours
     * @return list<string>
     */
    private static function hours(?array $openingHours): array
    {
        $hours = OpeningHours::fromInput($openingHours);

        return $hours->isDefined() ? explode(' ; ', $hours->summary()) : [];
    }
}
