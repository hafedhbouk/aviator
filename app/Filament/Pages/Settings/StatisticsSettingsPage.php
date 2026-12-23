<?php

declare(strict_types=1);

namespace App\Filament\Pages\Settings;

use App\Filament\Clusters\SettingsCluster;
use App\Filament\Forms\AmountField;
use App\Settings\StatisticsSettings;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Schemas\Components\Section;

/**
 * Statistiques (module I) : répartition des charges annuelles (Q58), durée de détention par
 * défaut (Q19) et seuils d'alerte (Q62) ; seuils de renouvellement de Q137 et Q142 (lot E8).
 */
class StatisticsSettingsPage extends SettingsPage
{
    protected static ?string $cluster = SettingsCluster::class;

    protected static ?string $navigationLabel = 'Statistiques';

    protected static ?int $navigationSort = 20;

    protected static ?string $slug = 'reglages/statistiques';

    protected static ?string $title = 'Statistiques';

    protected static function settingsClass(): string
    {
        return StatisticsSettings::class;
    }

    protected function fields(): array
    {
        return [
            Section::make('Charges des véhicules')
                ->description('La rentabilité est une estimation de gestion, pas un résultat comptable.')
                ->schema([
                    Toggle::make('spread_annual_costs')->label('Répartir l\'assurance et la vignette sur leur période de couverture')
                        ->helperText('Sinon, la charge compte en entier au mois d\'imputation de la dépense.'),
                    TextInput::make('default_holding_months')->label('Durée de détention par défaut (mois)')->integer()->required()
                        ->helperText('Prix d\'achat comptant réparti sur cette durée, sauf durée saisie sur la fiche du véhicule.'),
                ]),
            Section::make('Seuils d\'alerte')
                ->description('Vide = alerte désactivée.')
                ->schema([
                    AmountField::make('repair_alert_threshold')->label('Réparations sur 12 mois au-delà desquelles le véhicule est « à revoir » (HT)'),
                    TextInput::make('renewal_age_months')->label('Âge de renouvellement (mois)')->integer(),
                    TextInput::make('renewal_mileage')->label('Kilométrage de renouvellement')->integer(),
                    AmountField::make('renewal_margin_12_months')->label('Marge sur 12 mois sous laquelle le véhicule est à renouveler'),
                    TextInput::make('renewal_near_percent')->label('Approche d\'un seuil d\'âge ou de kilométrage (%)')->integer()->required()->minValue(0)->maxValue(50)
                        ->helperText('Renouvellement du parc : un véhicule à moins de ce pourcentage du seuil en est « proche ».'),
                ]),
        ];
    }
}
