<?php

use Spatie\LaravelSettings\Migrations\SettingsMigration;

/*
 * Pages publiques de l'espace client (L-23, D121, lot L16) : conditions de réservation en
 * ligne, politique de confidentialité et mot d'accueil de la page Contact, saisis par le
 * super admin. Vides au départ : aucun texte juridique n'est inventé (Q23).
 */
return new class extends SettingsMigration
{
    public function up(): void
    {
        $this->migrator->add('online.terms_text', null);
        $this->migrator->add('online.privacy_text', null);
        $this->migrator->add('online.contact_text', null);
    }

    public function down(): void
    {
        $this->migrator->delete('online.terms_text');
        $this->migrator->delete('online.privacy_text');
        $this->migrator->delete('online.contact_text');
    }
};
