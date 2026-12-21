<?php

use Spatie\LaravelSettings\Migrations\SettingsMigration;

/*
 * Bouton WhatsApp du site public (D136) : un seul numéro pour le site, donné par la direction
 * le 20/12/2026 (Q127). Vide : bouton masqué.
 */
return new class extends SettingsMigration
{
    public function up(): void
    {
        $this->migrator->add('online.site_whatsapp', '+216 26 781 781');
    }

    public function down(): void
    {
        $this->migrator->delete('online.site_whatsapp');
    }
};
