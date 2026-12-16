<?php

use Spatie\LaravelSettings\Migrations\SettingsMigration;

/*
 * Formulaire de contact du site public (D128, lot S5) : fermé tant que la déclaration à
 * l'INPDP n'est pas faite (Q67) ; messages gardés 12 mois en attendant Q124.
 */
return new class extends SettingsMigration
{
    public function up(): void
    {
        $this->migrator->add('online.site_contact_enabled', false);
        $this->migrator->add('online.site_message_months', 12);
    }

    public function down(): void
    {
        $this->migrator->delete('online.site_contact_enabled');
        $this->migrator->delete('online.site_message_months');
    }
};
