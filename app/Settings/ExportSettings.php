<?php

declare(strict_types=1);

namespace App\Settings;

use Spatie\LaravelSettings\Settings;

/**
 * Format des journaux comptables (D72), modifiable par le super admin sans code, à la
 * réponse du cabinet (Q1, Q82). Valeurs par défaut de Q82.
 */
class ExportSettings extends Settings
{
    /** Séparateur des champs CSV (« ; »). */
    public string $csv_separator;

    /** Format PHP des dates (« d/m/Y » = JJ/MM/AAAA). */
    public string $date_format;

    /** Séparateur décimal des montants (« , »), toujours 3 décimales. */
    public string $decimal_separator;

    public static function group(): string
    {
        return 'exports';
    }
}
