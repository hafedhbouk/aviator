<?php

use Spatie\LaravelSettings\Migrations\SettingsMigration;

/*
 * Check-list mécanique au retour (avenant « Évolutions du parc », lot E3b, Q133) : points
 * par défaut du plan, à confirmer avec les agences ; modifiables par le super admin.
 */
return new class extends SettingsMigration
{
    public function up(): void
    {
        $this->migrator->add('fleet.mechanical_checklist', ['Pneus', 'Freins', 'Niveaux', 'Voyants du tableau de bord']);
    }

    public function down(): void
    {
        $this->migrator->delete('fleet.mechanical_checklist');
    }
};
