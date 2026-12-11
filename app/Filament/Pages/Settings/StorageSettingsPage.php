<?php

declare(strict_types=1);

namespace App\Filament\Pages\Settings;

use App\Domain\Administration\StorageUsage;
use App\Filament\Clusters\SettingsCluster;
use App\Settings\StorageSettings;
use Filament\Forms\Components\TextInput;
use Filament\Schemas\Components\Section;

/**
 * Espace de stockage (Q68, D94) : quota de l'hébergement et seuil de l'alerte quotidienne
 * aux super admins. Quota vide = aucune alerte (valeur par défaut tant que Q108 n'est pas
 * renseignée).
 */
class StorageSettingsPage extends SettingsPage
{
    protected static ?string $cluster = SettingsCluster::class;

    protected static ?string $navigationLabel = 'Espace de stockage';

    protected static ?int $navigationSort = 22;

    protected static ?string $slug = 'reglages/espace-de-stockage';

    protected static ?string $title = 'Espace de stockage';

    protected static function settingsClass(): string
    {
        return StorageSettings::class;
    }

    protected function fields(): array
    {
        $usage = app(StorageUsage::class);
        $mb = fn (int $bytes): string => number_format($bytes / StorageUsage::BYTES_PER_MB, 0, ',', "\u{202F}");

        return [
            Section::make('Quota et alerte')
                ->description("Utilisé aujourd'hui : {$mb($usage->usedBytes())} Mo (fichiers {$mb($usage->filesBytes())} Mo, base de données {$mb($usage->databaseBytes())} Mo). Vérification chaque nuit ; au-delà du seuil, push « Espace de stockage » aux super admins, au plus une fois tous les 7 jours.")
                ->schema([
                    TextInput::make('quota_mb')->label('Quota de l\'hébergement (Mo)')->integer()
                        ->placeholder('Vide = aucune alerte')
                        ->helperText('Quota du compte chez l\'hébergeur (Q108), pas l\'espace libre du serveur.'),
                    TextInput::make('alert_percent')->label('Seuil d\'alerte (% du quota)')->integer()->required(),
                ]),
        ];
    }
}
