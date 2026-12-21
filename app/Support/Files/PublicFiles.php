<?php

declare(strict_types=1);

namespace App\Support\Files;

use App\Domain\Site\SiteImages;
use App\Models\Company;
use App\Models\VehicleCategory;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Storage;

/**
 * Fichiers publics de l'application (D21) : sans lien symbolique, ils restent sur le
 * disque privé et ne sont servis que par la route « public-files.show », en lecture
 * seule. Un fichier n'est servi que s'il remplit toutes les conditions :
 *
 * - il est dans la liste blanche : le logo enregistré sur la fiche société, la photo
 *   enregistrée sur une catégorie de véhicules (catalogue public, L-06) ou dans sa galerie de
 *   modèles (D133), ou l'image d'une
 *   page publiée ou d'une offre en ligne du site public (D122, SiteImages) ;
 * - son chemin commence par DIRECTORY, sans « .. » ni barre oblique inverse ;
 * - son extension et son type réel (lu dans le contenu) sont des images PNG, JPEG ou WebP.
 *
 * Un document client (pièce, permis, contrat) n'est donc jamais servi ici, même si
 * son chemin était recopié sur la fiche société.
 */
final class PublicFiles
{
    public const DISK = 'private';

    public const DIRECTORY = 'public-files';

    public const COMPANY_DIRECTORY = self::DIRECTORY.'/company';

    public const CATEGORY_DIRECTORY = self::DIRECTORY.'/categories';

    public const SITE_DIRECTORY = self::DIRECTORY.'/site';

    /** Extensions servies et type de contenu envoyé. SVG exclu (scripts possibles). */
    public const TYPES = [
        'png' => 'image/png',
        'jpg' => 'image/jpeg',
        'jpeg' => 'image/jpeg',
        'webp' => 'image/webp',
    ];

    /**
     * Le chemin a-t-il une forme acceptable pour un fichier public ?
     */
    public static function hasAllowedShape(string $path): bool
    {
        if (! str_starts_with($path, self::DIRECTORY.'/')
            || str_contains($path, '..')
            || str_contains($path, '\\')
            || str_contains($path, "\0")) {
            return false;
        }

        return self::contentType($path) !== null;
    }

    /**
     * Type de contenu attendu d'après l'extension, ou null si l'extension n'est pas servie.
     */
    public static function contentType(string $path): ?string
    {
        return self::TYPES[strtolower(pathinfo($path, PATHINFO_EXTENSION))] ?? null;
    }

    /**
     * Le chemin figure-t-il dans la liste blanche des fichiers publics ?
     */
    public static function isListed(string $path): bool
    {
        if (! self::hasAllowedShape($path)) {
            return false;
        }

        if (Company::current()?->logo_path === $path) {
            return true;
        }

        if (str_starts_with($path, self::SITE_DIRECTORY.'/')) {
            return app(SiteImages::class)->isPublic($path, CarbonImmutable::today());
        }

        // Photo principale ou photo de la galerie de modèles (D133) d'une catégorie.
        return str_starts_with($path, self::CATEGORY_DIRECTORY.'/')
            && VehicleCategory::query()
                ->where(fn ($query) => $query->where('photo_path', $path)->orWhereJsonContains('gallery', ['path' => $path]))
                ->exists();
    }

    /**
     * Le fichier déposé sous ce répertoire est-il une image acceptable (forme du chemin,
     * présence sur le disque, type réel lu dans le contenu) ? Contrôle des enregistrements :
     * un fichier renommé en .png est refusé.
     */
    public static function isStoredImage(?string $path, string $directory): bool
    {
        if ($path === null || ! str_starts_with($path, $directory.'/') || ! self::hasAllowedShape($path)) {
            return false;
        }

        $disk = Storage::disk(self::DISK);

        return $disk->exists($path) && $disk->mimeType($path) === self::contentType($path);
    }

    public static function url(string $path): string
    {
        return route('public-files.show', ['path' => $path]);
    }
}
