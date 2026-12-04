<?php

use Spatie\LaravelSettings\Migrations\SettingsMigration;

/*
 * Relation client (phase 7) : durée d'accès à une fiche après une recherche exacte (D60,
 * Q64), seuils des segments (D64). Valeurs par défaut réglables par le super admin.
 */
return new class extends SettingsMigration
{
    public function up(): void
    {
        $this->migrator->add('crm.search_grant_hours', 8);   // D60
        $this->migrator->add('crm.inactive_months', 6);      // D64
        $this->migrator->add('crm.loyal_min_rentals', 3);    // D64
    }

    public function down(): void
    {
        $this->migrator->delete('crm.search_grant_hours');
        $this->migrator->delete('crm.inactive_months');
        $this->migrator->delete('crm.loyal_min_rentals');
    }
};
