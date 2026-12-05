<?php

declare(strict_types=1);

namespace App\Domain\Maintenance;

use App\Models\Incident;
use App\Models\MaintenanceOrder;
use App\Support\Files\PrivateFiles;
use Illuminate\Validation\ValidationException;
use InvalidArgumentException;

/**
 * Pièces de la maintenance, contrôlées et rangées sur le disque privé (D21) : justificatif
 * d'une intervention (devis ou facture du fournisseur) sous le dossier de l'ordre, constat
 * d'un sinistre sous le dossier du sinistre.
 */
final class MaintenanceFiles
{
    /**
     * @return string|null chemin définitif, ou null si aucun nouveau fichier
     */
    public static function attach(MaintenanceOrder $order, mixed $file): ?string
    {
        return self::store($file, $order->file_path, "maintenance-orders/{$order->id}", 'file');
    }

    /**
     * @return string|null chemin définitif, ou null si aucun nouveau fichier
     */
    public static function attachReport(Incident $incident, mixed $file): ?string
    {
        return self::store($file, $incident->report_file_path, "incidents/{$incident->id}", 'report_file');
    }

    private static function store(mixed $file, ?string $current, string $directory, string $field): ?string
    {
        if (is_array($file)) {
            $file = array_values($file)[0] ?? null;
        }

        if (! is_string($file) || $file === '' || $file === $current) {
            return null;
        }

        try {
            return PrivateFiles::attach($file, $directory);
        } catch (InvalidArgumentException $exception) {
            throw ValidationException::withMessages([$field => $exception->getMessage()]);
        }
    }
}
