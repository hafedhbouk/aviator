<?php

use Spatie\LaravelSettings\Migrations\SettingsMigration;

/*
 * Site public (avenant D122, D126, lot S1) : ouverture distincte de celle de l'espace client,
 * fermé par défaut.
 */
return new class extends SettingsMigration
{
    public function up(): void
    {
        $this->migrator->add('online.site_enabled', false);
    }

    public function down(): void
    {
        $this->migrator->delete('online.site_enabled');
    }
};
