<?php

declare(strict_types=1);

namespace App\Domain\Administration;

use App\Support\Environment\EnvironmentProbe;
use App\Support\Files\PrivateFiles;
use Illuminate\Support\Facades\Storage;

/**
 * Espace utilisé par l'application (D94) : fichiers du disque privé (pièces, photos, exports,
 * sauvegardes locales) et taille de la base (tables et index, lue par EnvironmentProbe).
 * L'espace libre du disque vu par PHP n'est pas utilisé : sur un hébergement mutualisé, il
 * décrit le serveur entier, pas le quota du compte.
 */
class StorageUsage
{
    public const BYTES_PER_MB = 1024 * 1024;

    public function __construct(private readonly EnvironmentProbe $probe) {}

    public function filesBytes(): int
    {
        $disk = Storage::disk(PrivateFiles::DISK);
        $total = 0;

        foreach ($disk->allFiles() as $path) {
            $total += $disk->size($path);
        }

        return $total;
    }

    public function databaseBytes(): int
    {
        return $this->probe->databaseSizeBytes() ?? 0;
    }

    public function usedBytes(): int
    {
        return $this->filesBytes() + $this->databaseBytes();
    }

    /** Part du quota utilisée, en pour cent entier (arrondi inférieur). */
    public function percentOf(int $quotaMb): int
    {
        return intdiv($this->usedBytes() * 100, $quotaMb * self::BYTES_PER_MB);
    }
}
