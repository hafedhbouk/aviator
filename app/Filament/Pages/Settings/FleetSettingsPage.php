<?php

declare(strict_types=1);

namespace App\Filament\Pages\Settings;

use App\Filament\Clusters\SettingsCluster;
use App\Settings\FleetSettings;
use Filament\Forms\Components\TextInput;
use Filament\Schemas\Components\Section;

/**
 * Parc (avenant « Évolutions du parc », D146) : seuils de la santé du véhicule (lot E3).
 */
class FleetSettingsPage extends SettingsPage
{
    protected static ?string $cluster = SettingsCluster::class;

    protected static ?string $navigationLabel = 'Parc';

    protected static ?int $navigationSort = 12;

    protected static ?string $slug = 'reglages/parc';

    protected static ?string $title = 'Parc';

    protected static function settingsClass(): string
    {
        return FleetSettings::class;
    }

    protected function fields(): array
    {
        return [
            Section::make('Santé du véhicule')
                ->description('Seuils de l\'onglet « Santé » de la fiche et de la liste « Santé du parc ».')
                ->schema([
                    TextInput::make('health_watch_days')->label('Échéance d\'assurance, de visite ou de vignette « à prévoir » (jours avant)')
                        ->integer()->required(),
                    TextInput::make('health_financing_watch_days')->label('Fin de leasing ou de crédit « à décider » (jours avant)')
                        ->integer()->required(),
                ]),
        ];
    }
}
