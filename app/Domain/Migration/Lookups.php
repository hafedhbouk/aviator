<?php

declare(strict_types=1);

namespace App\Domain\Migration;

use App\Domain\Fleet\PlateNumber;
use App\Models\Agency;
use App\Models\Supplier;
use App\Models\Vehicle;
use App\Models\VehicleCategory;

/**
 * Correspondances des fichiers de reprise (D95) : agences par code (`DJE`, `SFX`, `SOU`,
 * `TUN`), catégories par code, fournisseurs par nom (sans accents ni casse), véhicules
 * par immatriculation (forme canonique). Lues une fois par fichier, sans portée d'agence :
 * la reprise est faite par le super admin, sur tout le parc.
 */
final class Lookups
{
    /** @var array<string, int>|null */
    private ?array $agencies = null;

    /** @var array<string, int>|null */
    private ?array $categories = null;

    /** @var array<string, list<int>>|null */
    private ?array $suppliers = null;

    public function agency(?string $code): ?int
    {
        if ($code === null) {
            return null;
        }

        $this->agencies ??= Agency::query()->where('is_active', true)->pluck('id', 'code')
            ->mapWithKeys(fn (int $id, string $code): array => [mb_strtoupper($code) => $id])->all();

        return $this->agencies[mb_strtoupper(trim($code))] ?? null;
    }

    public function category(?string $code): ?int
    {
        if ($code === null) {
            return null;
        }

        $this->categories ??= VehicleCategory::query()->where('is_active', true)->pluck('id', 'code')
            ->mapWithKeys(fn (int $id, string $code): array => [mb_strtoupper($code) => $id])->all();

        return $this->categories[mb_strtoupper(trim($code))] ?? null;
    }

    /**
     * Fournisseur actif de ce nom ; null s'il n'existe pas ou si plusieurs portent le
     * même nom (ambigu : à corriger dans les fournisseurs avant la reprise).
     */
    public function supplier(?string $name): ?int
    {
        if ($name === null) {
            return null;
        }

        if ($this->suppliers === null) {
            $this->suppliers = [];

            foreach (Supplier::query()->where('is_active', true)->get(['id', 'name']) as $supplier) {
                $this->suppliers[Cells::key($supplier->name)][] = $supplier->id;
            }
        }

        $ids = $this->suppliers[Cells::key($name)] ?? [];

        return count($ids) === 1 ? $ids[0] : null;
    }

    public function vehicleByPlate(?string $plate): ?Vehicle
    {
        if ($plate === null) {
            return null;
        }

        return Vehicle::query()->withoutGlobalScopes()->where('plate_number', PlateNumber::canonical($plate))->first();
    }
}
