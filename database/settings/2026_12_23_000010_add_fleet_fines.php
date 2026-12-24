<?php

use Spatie\LaravelSettings\Migrations\SettingsMigration;

/*
 * Amendes (avenant « Évolutions du parc », lot E6) : marge autour du départ et du retour
 * d'un contrat (Q136, 2 h) et alerte avant l'échéance de paiement (Q140, 7 jours), valeurs
 * par défaut acceptées le 22/12/2026.
 */
return new class extends SettingsMigration
{
    public function up(): void
    {
        $this->migrator->add('fleet.fines_margin_hours', 2);
        $this->migrator->add('fleet.fines_alert_days', 7);
    }

    public function down(): void
    {
        $this->migrator->delete('fleet.fines_margin_hours');
        $this->migrator->delete('fleet.fines_alert_days');
    }
};
