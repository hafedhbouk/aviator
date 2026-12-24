<?php

use Spatie\LaravelSettings\Migrations\SettingsMigration;

/*
 * Réglages du parc (avenant « Évolutions du parc », D146) : seuils de la santé du véhicule
 * (lot E3), valeurs par défaut acceptées le 22/12/2026 (D147).
 */
return new class extends SettingsMigration
{
    public function up(): void
    {
        $this->migrator->add('fleet.health_watch_days', 30);
        $this->migrator->add('fleet.health_financing_watch_days', 90);
    }

    public function down(): void
    {
        $this->migrator->delete('fleet.health_watch_days');
        $this->migrator->delete('fleet.health_financing_watch_days');
    }
};
