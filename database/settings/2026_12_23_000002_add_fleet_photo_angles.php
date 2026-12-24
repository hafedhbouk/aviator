<?php

use Spatie\LaravelSettings\Migrations\SettingsMigration;

/*
 * Angles des photos d'état des lieux (avenant « Évolutions du parc », lot E4, D141, Q132) :
 * valeurs par défaut acceptées le 22/12/2026, aucun angle obligatoire.
 */
return new class extends SettingsMigration
{
    public function up(): void
    {
        $this->migrator->add('fleet.photo_angles', ['Avant', 'Arrière', 'Côté gauche', 'Côté droit', 'Compteur', 'Intérieur']);
    }

    public function down(): void
    {
        $this->migrator->delete('fleet.photo_angles');
    }
};
