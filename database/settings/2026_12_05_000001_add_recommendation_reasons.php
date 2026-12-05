<?php

use Spatie\LaravelSettings\Migrations\SettingsMigration;

/*
 * Motifs des recommandations (phase 7, lot L6, D62, Q17) : liste fermée, réglable par le
 * super admin (code => libellé). Valeur par défaut en attendant la validation du cadre
 * juridique (Q17, Q67) ; « other » exige un commentaire factuel.
 */
return new class extends SettingsMigration
{
    public function up(): void
    {
        $this->migrator->add('crm.recommendation_reasons', [
            'no_incident' => 'Location sans incident',
            'on_time_payments' => 'Règlements à l\'échéance',
            'loyal_customer' => 'Client fidèle',
            'unpaid' => 'Impayé',
            'unsettled_damage' => 'Dommage non réglé',
            'serious_delay' => 'Retard grave',
            'no_show' => 'Réservation non honorée',
            'behaviour' => 'Comportement',
            'forged_document' => 'Document falsifié',
            'other' => 'Autre motif factuel',
        ]);
    }

    public function down(): void
    {
        $this->migrator->delete('crm.recommendation_reasons');
    }
};
