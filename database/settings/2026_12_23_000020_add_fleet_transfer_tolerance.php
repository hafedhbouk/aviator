<?php

use Spatie\LaravelSettings\Migrations\SettingsMigration;

/*
 * Transferts entre agences (avenant « Évolutions du parc », lot E7, Q138) : écart de
 * kilométrage toléré entre le trajet prévu et le trajet relevé, 50 km (réponse du 22/12/2026).
 */
return new class extends SettingsMigration
{
    public function up(): void
    {
        $this->migrator->add('fleet.transfer_mileage_tolerance_km', 50);
    }

    public function down(): void
    {
        $this->migrator->delete('fleet.transfer_mileage_tolerance_km');
    }
};
