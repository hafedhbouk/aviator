<?php

use Spatie\LaravelSettings\Migrations\SettingsMigration;

/*
 * Espace client en ligne (phase 11, D109, D114, D116, D121) : fermé par défaut, ouvert par
 * le super admin une fois la recette passée. Valeurs par défaut du plan, réglables sans
 * code aux réponses de la direction (Q22, Q23).
 */
return new class extends SettingsMigration
{
    public function up(): void
    {
        $this->migrator->add('online.enabled', false);
        $this->migrator->add('online.auto_confirm', false);
        $this->migrator->add('online.pending_expiry_hours', 24);
        $this->migrator->add('online.change_deadline_hours', 48);
        $this->migrator->add('online.public_texts_published', false);
    }

    public function down(): void
    {
        $this->migrator->delete('online.enabled');
        $this->migrator->delete('online.auto_confirm');
        $this->migrator->delete('online.pending_expiry_hours');
        $this->migrator->delete('online.change_deadline_hours');
        $this->migrator->delete('online.public_texts_published');
    }
};
