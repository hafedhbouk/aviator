<?php

use Spatie\LaravelSettings\Migrations\SettingsMigration;

/*
 * Phase 9, lot L15 (D94) : quota de l'hébergement, vide tant que Q108 n'est pas renseignée
 * (aucune alerte), et seuil de l'alerte d'espace de stockage (Q68 : 80 %).
 */
return new class extends SettingsMigration
{
    public function up(): void
    {
        $this->migrator->add('storage.quota_mb', null);
        $this->migrator->add('storage.alert_percent', 80);
    }

    public function down(): void
    {
        $this->migrator->delete('storage.quota_mb');
        $this->migrator->delete('storage.alert_percent');
    }
};
