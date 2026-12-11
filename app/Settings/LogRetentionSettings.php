<?php

declare(strict_types=1);

namespace App\Settings;

use Spatie\LaravelSettings\Settings;

/**
 * Durées de conservation des journaux, en mois (Q77, D91), modifiables par le super admin.
 * Vides par défaut : la purge reste désactivée tant que la direction et le conseil juridique
 * ne les ont pas fixées (valeurs proposées : audit 60, sécurité 12, accès aux clients 12).
 */
class LogRetentionSettings extends Settings
{
    public ?int $audit_months;

    public ?int $security_months;

    public ?int $customer_access_months;

    public static function group(): string
    {
        return 'log_retention';
    }
}
