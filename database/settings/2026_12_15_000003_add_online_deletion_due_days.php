<?php

use Spatie\LaravelSettings\Migrations\SettingsMigration;

/*
 * Suppression de compte (L-05, D119, lot L17) : délai de traitement d'une demande par le
 * super admin, 30 jours par défaut en attendant la réponse de la direction (Q118).
 */
return new class extends SettingsMigration
{
    public function up(): void
    {
        $this->migrator->add('online.deletion_due_days', 30);
    }

    public function down(): void
    {
        $this->migrator->delete('online.deletion_due_days');
    }
};
