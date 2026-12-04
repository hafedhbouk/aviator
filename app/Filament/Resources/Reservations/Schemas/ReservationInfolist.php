<?php

namespace App\Filament\Resources\Reservations\Schemas;

use Filament\Schemas\Components\View;
use Filament\Schemas\Schema;

/**
 * Fiche d'une réservation, en lecture (BO-Resa-Detail) : cartes Véhicule, Période et agences,
 * Client, Estimation (devis figé, C-06) et Historique (J-05), lues par ReservationCards.
 */
class ReservationInfolist
{
    public static function configure(Schema $schema): Schema
    {
        return $schema->components([
            View::make('filament.reservations.cards')->columnSpanFull(),
        ]);
    }
}
