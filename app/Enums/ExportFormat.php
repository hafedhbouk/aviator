<?php

declare(strict_types=1);

namespace App\Enums;

/**
 * Format d'un fichier d'export (H-05, D72).
 */
enum ExportFormat: string
{
    case Xlsx = 'xlsx';
    case Csv = 'csv';

    public function label(): string
    {
        return match ($this) {
            self::Xlsx => 'Excel (.xlsx)',
            self::Csv => 'CSV',
        };
    }
}
