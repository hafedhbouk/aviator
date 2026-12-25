<?php

use Spatie\LaravelSettings\Migrations\SettingsMigration;

/*
 * Manque de véhicules au planning (complément « Évolutions du parc », lot C5a, Q145) :
 * réservations des 7 prochains jours, par catégorie, affichage seul (réponse de la direction
 * du 25/12/2026, D150). 0 : pas de détection.
 */
return new class extends SettingsMigration
{
    public function up(): void
    {
        $this->migrator->add('fleet.shortage_horizon_days', 7);
    }

    public function down(): void
    {
        $this->migrator->delete('fleet.shortage_horizon_days');
    }
};
