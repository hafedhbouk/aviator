<?php

use Spatie\LaravelSettings\Migrations\SettingsMigration;

/*
 * Phase 9, lot L1 : réglages des statistiques (Q19, Q58, Q62 par défaut) et durées de
 * conservation des journaux (Q77 : vides, purge désactivée).
 */
return new class extends SettingsMigration
{
    public function up(): void
    {
        $this->migrator->add('stats.spread_annual_costs', true);
        $this->migrator->add('stats.default_holding_months', 48);
        $this->migrator->add('stats.repair_alert_threshold', null);
        $this->migrator->add('stats.renewal_age_months', null);
        $this->migrator->add('stats.renewal_mileage', null);

        $this->migrator->add('log_retention.audit_months', null);
        $this->migrator->add('log_retention.security_months', null);
        $this->migrator->add('log_retention.customer_access_months', null);
    }

    public function down(): void
    {
        foreach (['spread_annual_costs', 'default_holding_months', 'repair_alert_threshold', 'renewal_age_months', 'renewal_mileage'] as $name) {
            $this->migrator->delete('stats.'.$name);
        }

        foreach (['audit_months', 'security_months', 'customer_access_months'] as $name) {
            $this->migrator->delete('log_retention.'.$name);
        }
    }
};
