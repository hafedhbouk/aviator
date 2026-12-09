<?php

declare(strict_types=1);

namespace App\Settings;

use Spatie\LaravelSettings\Settings;

/**
 * Espace de stockage (Q68, D94) : quota de l'hébergement en Mo (vide = aucune alerte, Q108)
 * et seuil de l'alerte, en pour cent du quota (80 par défaut, Q68).
 */
class StorageSettings extends Settings
{
    public ?int $quota_mb;

    public int $alert_percent;

    public static function group(): string
    {
        return 'storage';
    }
}
