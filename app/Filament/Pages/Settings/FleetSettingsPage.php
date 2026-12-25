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
 * check-list mécanique au retour (lot E3b, Q133), angles des photos (lot E4, Q132).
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
            Section::make('Sinistres')
                ->description('Relance de l\'assureur : notification push aux gestionnaires de la maintenance quand un sinistre non clos reste sans nouvelle de l\'assureur. 0 : pas de relance.')
                ->schema([
                    TextInput::make('incident_reminder_days')->label('Relancer l\'assureur après (jours sans nouvelle)')
                        ->integer()->required(),
                ]),
            Section::make('Amendes')
                ->description('Recherche du contrat d\'après la date et l\'heure de l\'infraction, et alerte au siège avant l\'échéance de paiement.')
                ->schema([
                    TextInput::make('fines_margin_hours')->label('Vérification demandée à moins de (heures) d\'un départ ou d\'un retour')
                        ->integer()->required(),
                    TextInput::make('fines_alert_days')->label('Alerte avant l\'échéance de paiement (jours)')
                        ->integer()->required(),
                ]),
            Section::make('Transferts entre agences')
                ->description('À la réception, l\'écart entre le kilométrage parcouru et la distance prévue est signalé au-delà de cette tolérance. Au planning, les réservations sans véhicule libre sont signalées avec les véhicules libres des autres agences ; 0 jour : pas de signalement.')
                ->schema([
                    TextInput::make('transfer_mileage_tolerance_km')->label('Écart de kilométrage toléré (km)')
                        ->integer()->required(),
                    TextInput::make('shortage_horizon_days')->label('Manque de véhicules signalé pour les départs des prochains (jours)')
                        ->integer()->required(),
                ]),
            Section::make('Photos des états des lieux')
                ->description('Angle choisi à chaque photo, facultatif ; la comparaison départ / retour suit cet ordre. Vide : photos sans angle.')
                ->schema([
                    TagsInput::make('photo_angles')->label('Angles')->placeholder('Ajouter un angle')->reorderable(),
                ]),
            Section::make('Check-list mécanique au retour')
                ->description('Points contrôlés à l\'état des lieux de retour : bon, à surveiller ou à réparer. Vide : pas de check-list. Liste à confirmer avec les agences.')
                ->schema([
                    TagsInput::make('mechanical_checklist')->label('Points contrôlés')->placeholder('Ajouter un point')->reorderable(),
                ]),
        ];
    }
}
