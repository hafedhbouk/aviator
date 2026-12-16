<?php

declare(strict_types=1);

namespace App\Domain\CustomerPortal\Booking;

use App\Domain\Availability\Period;
use App\Domain\CustomerPortal\Catalogue\CatalogueAgency;

/**
 * Recherche validée de l'espace client (L-07) : agence de départ (retour à la même agence,
 * Q3), période et nombre de jours facturés. Construite seulement par OnlineBooking::criteria.
 */
final readonly class SearchCriteria
{
    public const DATE_FORMAT = 'Y-m-d\TH:i';

    public function __construct(
        public CatalogueAgency $agency,
        public Period $period,
        public int $billableDays,
    ) {}

    /**
     * Paramètres d'adresse de la recherche (résultats, devis, retour après connexion).
     *
     * @return array{agence: string, depart: string, retour: string}
     */
    public function query(): array
    {
        return [
            'agence' => $this->agency->code,
            'depart' => $this->period->startsAt->format(self::DATE_FORMAT),
            'retour' => $this->period->endsAt->format(self::DATE_FORMAT),
        ];
    }
}
