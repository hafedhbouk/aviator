<?php

declare(strict_types=1);

namespace App\Domain\Site;

use App\Models\SiteOffer;
use App\Models\SitePage;
use App\Support\Files\PublicFiles;
use App\Support\Files\PublicPhotos;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use InvalidArgumentException;

/**
 * Images du site public, sous PublicFiles::SITE_DIRECTORY du disque privé (D21).
 *
 * - Le public ne reçoit que celles d'une page publiée ou d'une offre en ligne ; celles d'un
 *   brouillon ne sont visibles que du super admin (aperçu).
 * - Chaque dépôt est redessiné en WebP réduit, sans métadonnées (PublicPhotos, lot S7).
 * - Une image que plus aucun brouillon, page publiée ni offre n'utilise est effacée.
 */
final readonly class SiteImages
{
    public function __construct(private PublicPhotos $photos) {}

    /**
     * Chemin déposé par le formulaire, contrôlé sur le contenu réel du fichier.
     *
     * @throws ValidationException
     */
    public function accept(mixed $value, string $field): ?string
    {
        // Filament transmet un fichier unique sous forme de tableau selon la version.
        if (is_array($value)) {
            $value = array_values($value)[0] ?? null;
        }

        if ($value === null || $value === '') {
            return null;
        }

        if (! is_string($value) || ! PublicFiles::isStoredImage($value, PublicFiles::SITE_DIRECTORY)) {
            throw ValidationException::withMessages([$field => 'L\'image doit être un fichier PNG, JPEG ou WebP déposé par ce formulaire.']);
        }

        return $value;
    }

    /**
     * Version redessinée d'une image acceptée, à appeler dans la transaction de l'enregistrement ;
     * l'original est effacé ensuite, s'il ne sert plus.
     *
     * @throws ValidationException
     */
    public function optimize(?string $path, string $field): ?string
    {
        if ($path === null) {
            return null;
        }

        try {
            $optimized = $this->photos->optimize($path);
        } catch (InvalidArgumentException) {
            throw ValidationException::withMessages([$field => 'Image illisible ou trop grande : choisissez une photo de 40 millions de pixels au plus.']);
        }

        if ($optimized !== $path) {
            $this->prune([$path]);
        }

        return $optimized;
    }

    public function isPublic(string $path, CarbonImmutable $today): bool
    {
        foreach (SitePage::query()->whereNotNull('published')->get() as $page) {
            if (in_array($path, SiteContent::fromArray($page->published ?? [])->images(), true)) {
                return true;
            }
        }

        $date = $today->toDateString();

        return SiteOffer::query()->where('image_path', $path)->where('is_published', true)
            ->where('starts_on', '<=', $date)->where('ends_on', '>=', $date)->exists();
    }

    /** L'image est-elle utilisée par un brouillon, une page publiée ou une offre ? */
    public function isUsed(string $path): bool
    {
        foreach (SitePage::query()->get() as $page) {
            foreach ([$page->draft, $page->published ?? []] as $version) {
                if (in_array($path, SiteContent::fromArray($version)->images(), true)) {
                    return true;
                }
            }
        }

        return SiteOffer::query()->where('image_path', $path)->exists();
    }

    /**
     * Efface, après la validation de la transaction, celles de ces images qui ne servent plus.
     *
     * @param  list<string>  $paths
     */
    public function prune(array $paths): void
    {
        DB::afterCommit(function () use ($paths): void {
            foreach (array_unique($paths) as $path) {
                if (str_starts_with($path, PublicFiles::SITE_DIRECTORY.'/') && ! $this->isUsed($path)) {
                    Storage::disk(PublicFiles::DISK)->delete($path);
                }
            }
        });
    }
}
