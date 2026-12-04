<?php

declare(strict_types=1);

namespace App\Filament\Pages\Settings;

use App\Filament\Clusters\SettingsCluster;
use App\Settings\CrmSettings;
use Filament\Forms\Components\KeyValue;
use Filament\Forms\Components\TextInput;
use Filament\Schemas\Components\Section;

/**
 * Relation client : durée d'accès à une fiche après une recherche (D60), seuils des
 * segments (D64) et motifs des recommandations (D62).
 */
class CrmSettingsPage extends SettingsPage
{
    protected static ?string $cluster = SettingsCluster::class;

    protected static ?string $navigationLabel = 'Relation client';

    protected static ?int $navigationSort = 17;

    protected static ?string $slug = 'reglages/relation-client';

    protected static ?string $title = 'Relation client';

    protected static function settingsClass(): string
    {
        return CrmSettings::class;
    }

    protected function fields(): array
    {
        return [
            Section::make('Accès aux fiches')->columns(2)->schema([
                TextInput::make('search_grant_hours')->label('Accès à une fiche après une recherche')->required()->integer()->suffix('heures')
                    ->helperText('D60 : 8 h par défaut. Pour l\'admin et les agences ; le super admin voit toutes les fiches.'),
            ]),
            Section::make('Segments')->columns(2)->schema([
                TextInput::make('inactive_months')->label('Client inactif après')->required()->integer()->suffix('mois')
                    ->helperText('D64 : 6 mois sans location par défaut.'),
                TextInput::make('loyal_min_rentals')->label('Client fidèle à partir de')->required()->integer()->suffix('locations sur 12 mois')
                    ->helperText('D64 : 3 locations par défaut.'),
            ]),
            Section::make('Réclamations')->columns(2)->schema([
                TextInput::make('complaint_due_days')->label('Échéance d’une réclamation')->required()->integer()->minValue(1)->maxValue(60)->suffix('jours')
                    ->helperText('K-15, Q99 : 3 jours par défaut, à confirmer. Échéance proposée à l’ouverture, modifiable.'),
            ]),
            Section::make('Motifs des recommandations')->schema([
                KeyValue::make('recommendation_reasons')->label('Motifs (liste fermée)')->required()
                    ->keyLabel('Code')->valueLabel('Libellé affiché')->addActionLabel('Ajouter un motif')
                    ->helperText('D62, Q17 : motifs uniquement factuels, à valider par le conseil juridique. Le code « other » exige un commentaire. Un motif retiré reste affiché sur les recommandations déjà saisies.'),
            ]),
        ];
    }
}
