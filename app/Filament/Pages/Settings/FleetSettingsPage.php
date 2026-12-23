<?php

declare(strict_types=1);

namespace App\Filament\Pages\Settings;

use App\Filament\Clusters\SettingsCluster;
use App\Settings\FleetSettings;
use Filament\Forms\Components\TagsInput;
use Filament\Forms\Components\TextInput;
use Filament\Schemas\Components\Section;

/**
 * Parc (avenant « Évolutions du parc », D146) : seuils de la santé du véhicule (lot E3),
 * check-list mécanique au retour (lot E3b, Q133).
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
            Section::make('Check-list mécanique au retour')
                ->description('Points contrôlés à l\'état des lieux de retour : bon, à surveiller ou à réparer. Vide : pas de check-list. Liste à confirmer avec les agences.')
                ->schema([
                    TagsInput::make('mechanical_checklist')->label('Points contrôlés')->placeholder('Ajouter un point')->reorderable(),
                ]),
        ];
    }
}
