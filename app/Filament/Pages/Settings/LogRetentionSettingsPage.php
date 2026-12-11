<?php

declare(strict_types=1);

namespace App\Filament\Pages\Settings;

use App\Filament\Clusters\SettingsCluster;
use App\Settings\LogRetentionSettings;
use Filament\Forms\Components\TextInput;
use Filament\Schemas\Components\Section;

/**
 * Conservation des journaux (Q77, D91) : au-delà de la durée, les entrées sont purgées chaque
 * nuit. Durée vide = aucune purge (valeur par défaut tant que Q77 n'est pas tranchée).
 */
class LogRetentionSettingsPage extends SettingsPage
{
    protected static ?string $cluster = SettingsCluster::class;

    protected static ?string $navigationLabel = 'Conservation des journaux';

    protected static ?int $navigationSort = 21;

    protected static ?string $slug = 'reglages/conservation-des-journaux';

    protected static ?string $title = 'Conservation des journaux';

    protected static function settingsClass(): string
    {
        return LogRetentionSettings::class;
    }

    protected function fields(): array
    {
        return [
            Section::make('Durées de conservation (mois)')
                ->description('Vide = aucune purge. Durées à fixer avec la direction et le conseil juridique (loi 2004-63, Q77).')
                ->schema([
                    TextInput::make('audit_months')->label('Journal d\'audit (historique des documents métier)')->integer()
                        ->placeholder('Proposé : 60'),
                    TextInput::make('security_months')->label('Journal de sécurité (connexions, échecs, blocages)')->integer()
                        ->placeholder('Proposé : 12'),
                    TextInput::make('customer_access_months')->label('Accès aux données clients (carnet, recherches, refus)')->integer()
                        ->placeholder('Proposé : 12'),
                ]),
        ];
    }
}
