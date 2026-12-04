<?php

declare(strict_types=1);

namespace App\Filament\Tables;

use App\Models\Vehicle;
use Closure;
use Filament\Tables\Columns\ViewColumn;

/**
 * Colonne « Véhicule » des tableaux (04-tableaux-graphiques §1, point 5) : vignette
 * x-av.vehicle-image (format thumb), modèle et immatriculation.
 */
final class VehicleColumn
{
    /**
     * @param  (Closure(mixed): (Vehicle|string|null))|null  $using  véhicule de la ligne (la ligne elle-même par défaut), ou texte à afficher sans véhicule
     */
    public static function make(string $name = 'vehicle', string $label = 'Véhicule', ?Closure $using = null): ViewColumn
    {
        return ViewColumn::make($name)
            ->label($label)
            ->view('filament.tables.vehicle-cell')
            ->state(fn (mixed $record): Vehicle|string|null => $using !== null ? $using($record) : ($record instanceof Vehicle ? $record : data_get($record, $name)));
    }
}
