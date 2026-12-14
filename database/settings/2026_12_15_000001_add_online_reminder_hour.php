<?php

use Spatie\LaravelSettings\Migrations\SettingsMigration;

/*
 * Rappels au client la veille du départ et la veille du retour (L-20, D120, lot L15) : heure
 * d'envoi, 18 h par défaut, en attendant la réponse de la direction (Q122).
 */
return new class extends SettingsMigration
{
    public function up(): void
    {
        $this->migrator->add('online.reminder_hour', 18);
    }

    public function down(): void
    {
        $this->migrator->delete('online.reminder_hour');
    }
};
