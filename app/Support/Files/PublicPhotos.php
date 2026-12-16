<?php

declare(strict_types=1);

namespace App\Support\Files;

use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use InvalidArgumentException;

/**
 * Photos montrées aux visiteurs (catégories, pages et offres du site, lot S7) : redessinées à
 * l'enregistrement par ImageReencoder, en WebP réduit. Position GPS et autres métadonnées
 * disparaissent. Une photo déjà redessinée, reconnue à son nom, n'est jamais recompressée.
 */
final readonly class PublicPhotos
{
    /** Les dépôts de Filament portent un nom aléatoire sans ce préfixe. */
    private const PREFIX = 'photo-';

    public function __construct(private ImageReencoder $reencoder) {}

    public static function isOptimized(string $path): bool
    {
        return str_starts_with(basename($path), self::PREFIX) && str_ends_with($path, '.webp');
    }

    /**
     * Écrit la version redessinée à côté de l'original et rend son chemin. L'original n'est pas
     * effacé : l'appelant le fait après la validation de sa transaction, s'il ne sert plus.
     *
     * @throws InvalidArgumentException image illisible ou trop grande
     */
    public function optimize(string $path): string
    {
        if (self::isOptimized($path)) {
            return $path;
        }

        $disk = Storage::disk(PublicFiles::DISK);
        $photo = $this->reencoder->webPhoto((string) $disk->get($path));
        $target = dirname($path).'/'.self::PREFIX.Str::lower((string) Str::ulid()).'.webp';
        $disk->put($target, $photo['bytes']);

        return $target;
    }
}
