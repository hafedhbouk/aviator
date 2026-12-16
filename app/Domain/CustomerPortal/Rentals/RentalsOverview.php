<?php

declare(strict_types=1);

namespace App\Domain\CustomerPortal\Rentals;

/**
 * Les trois onglets de C-Locations (L-13) : à venir, en cours, passées.
 */
final readonly class RentalsOverview
{
    /**
     * @param  list<RentalCard>  $upcoming  réservations en attente ou confirmées, par départ
     * @param  list<RentalCard>  $current  contrats ouverts (départ en préparation ou en cours)
     * @param  list<RentalCard>  $past  locations rendues et réservations closes, les plus récentes d'abord
     * @param  int  $olderCount  passées au-delà de la liste affichée
     */
    public function __construct(
        public array $upcoming,
        public array $current,
        public array $past,
        public int $olderCount,
    ) {}

    /** Onglet ouvert par défaut : en cours, sinon à venir, sinon passées. */
    public function defaultTab(): string
    {
        return match (true) {
            $this->current !== [] => MyRentals::TAB_CURRENT,
            $this->upcoming !== [] => MyRentals::TAB_UPCOMING,
            $this->past !== [] => MyRentals::TAB_PAST,
            default => MyRentals::TAB_CURRENT,
        };
    }
}
