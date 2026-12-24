<?php

use Spatie\LaravelSettings\Migrations\SettingsMigration;

/*
 * Délai de relance de l'assureur d'un sinistre (avenant « Évolutions du parc », lot E5, Q139) :
 * 15 jours, valeur par défaut acceptée le 22/12/2026.
 */
return new class extends SettingsMigration
{
    public function up(): void
    {
        $this->migrator->add('fleet.incident_reminder_days', 15);
    }

    public function down(): void
    {
        $this->migrator->delete('fleet.incident_reminder_days');
    }
};
