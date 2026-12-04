<?php

use Spatie\LaravelSettings\Migrations\SettingsMigration;

/*
 * Réclamations (phase 7, lot L8, K-15) : échéance proposée à l'ouverture, en jours.
 * Valeur par défaut (3 jours, maquette BO-CRM) en attendant la décision d'Aviator (Q99).
 */
return new class extends SettingsMigration
{
    public function up(): void
    {
        $this->migrator->add('crm.complaint_due_days', 3);
    }

    public function down(): void
    {
        $this->migrator->delete('crm.complaint_due_days');
    }
};
