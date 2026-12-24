<?php

use Spatie\LaravelSettings\Migrations\SettingsMigration;

/*
 * Renouvellement du parc (avenant « Évolutions du parc », lot E8, Q137, Q142) : seuils d'âge
 * et de kilométrage de l'indicateur I-16 (Q62) repris par la liste « Renouvellement du parc ».
 * Valeurs par défaut de Q137 (5 ans, 100 000 km), posées seulement si le super admin n'a encore
 * rien saisi ; nouveaux réglages : marge sur 12 mois (1 000 DT) et approche d'un seuil (5 %).
 */
return new class extends SettingsMigration
{
    public function up(): void
    {
        $this->migrator->update('stats.renewal_age_months', fn (?int $months): int => $months ?? 60);
        $this->migrator->update('stats.renewal_mileage', fn (?int $mileage): int => $mileage ?? 100000);
        $this->migrator->add('stats.renewal_margin_12_months', '1000.000');
        $this->migrator->add('stats.renewal_near_percent', 5);
    }

    public function down(): void
    {
        // Les seuils d'âge et de kilométrage gardent leur valeur : elle a pu être saisie depuis.
        $this->migrator->delete('stats.renewal_margin_12_months');
        $this->migrator->delete('stats.renewal_near_percent');
    }
};
