<?php

declare(strict_types=1);

namespace App\Domain\Maintenance;

use App\Models\MaintenanceOrder;
use App\Support\Files\PrivateFiles;
use Illuminate\Validation\ValidationException;
use InvalidArgumentException;

/**
 * Justificatif d'une intervention (devis ou facture du fournisseur) : fichier déposé,
 * contrôlé et rangé sur le disque privé, sous le dossier de l'ordre (D21).
 */
final class MaintenanceFiles
{
    /**
     * @return string|null chemin définitif, ou null si aucun nouveau fichier
     */
    public static function attach(MaintenanceOrder $order, mixed $file): ?string
    {
        if (is_array($file)) {
            $file = array_values($file)[0] ?? null;
        }

        if (! is_string($file) || $file === '' || $file === $order->file_path) {
            return null;
        }

        try {
            return PrivateFiles::attach($file, "maintenance-orders/{$order->id}");
        } catch (InvalidArgumentException $exception) {
            throw ValidationException::withMessages(['file' => $exception->getMessage()]);
        }
    }
}
