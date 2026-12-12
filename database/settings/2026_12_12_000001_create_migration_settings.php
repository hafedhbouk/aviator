<?php

use Spatie\LaravelSettings\Migrations\SettingsMigration;

/*
 * Phase 10, lot L3 : traitement des sommes reprises, en attendant le cabinet (D98, Q109 ;
 * D99, Q111).
 */
return new class extends SettingsMigration
{
    public function up(): void
    {
        $this->migrator->add('migration.legacy_payments_mode', 'legacy_method');
        $this->migrator->add('migration.cash_deposits_in_float', false);
    }

    public function down(): void
    {
        $this->migrator->delete('migration.legacy_payments_mode');
        $this->migrator->delete('migration.cash_deposits_in_float');
    }
};
