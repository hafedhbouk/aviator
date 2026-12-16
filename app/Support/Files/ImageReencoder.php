<?php

declare(strict_types=1);

namespace App\Support\Files;

use GdImage;
use InvalidArgumentException;

/**
 * Ré-encodage des images envoyées par le navigateur (D44, D45), avec l'extension GD
 * (présente chez l'hébergeur, aucun paquet) :
 *
 * - le contenu est contrôlé (JPEG, PNG ou WebP réels, taille en pixels bornée) : un
 *   fichier qui n'est pas une image, même renommé en `.jpg`, est refusé ;
 * - l'image est redessinée, puis réécrite : les métadonnées (EXIF, position GPS) et
 *   tout contenu caché disparaissent ;
 * - photo : plus grand côté ramené à 1 600 px, JPEG qualité 75 ; signature : PNG, fond
 *   transparent conservé ;
 * - photo publique du site (lot S7) : plus grand côté ramené à 1 280 px, WebP, remise droite
 *   d'après l'orientation EXIF avant que celle-ci ne disparaisse.
 */
final class ImageReencoder
{
    public const MAX_SIDE = 1600;

    public const JPEG_QUALITY = 75;

    public const WEB_MAX_SIDE = 1280;

    public const WEBP_QUALITY = 75;

    /** Au-delà, l'image n'est pas décodée (mémoire du mutualisé). */
    public const MAX_PIXELS = 40_000_000;

    private const ACCEPTED = [IMAGETYPE_JPEG, IMAGETYPE_PNG, IMAGETYPE_WEBP];

    /**
     * @return array{bytes: string, width: int, height: int}
     */
    public function photo(string $bytes): array
    {
        $image = $this->decode($bytes);
        [$width, $height] = $this->fit(imagesx($image), imagesy($image));

        $canvas = $this->canvas($width, $height, transparent: false);
        imagecopyresampled($canvas, $image, 0, 0, 0, 0, $width, $height, imagesx($image), imagesy($image));

        ob_start();
        imagejpeg($canvas, null, self::JPEG_QUALITY);

        return ['bytes' => (string) ob_get_clean(), 'width' => $width, 'height' => $height];
    }

    /**
     * @return array{bytes: string, width: int, height: int}
     */
    public function signature(string $bytes): array
    {
        $image = $this->decode($bytes, [IMAGETYPE_PNG]);
        [$width, $height] = $this->fit(imagesx($image), imagesy($image));

        $canvas = $this->canvas($width, $height, transparent: true);
        imagecopyresampled($canvas, $image, 0, 0, 0, 0, $width, $height, imagesx($image), imagesy($image));

        ob_start();
        imagepng($canvas, null, 9);

        return ['bytes' => (string) ob_get_clean(), 'width' => $width, 'height' => $height];
    }

    /**
     * Photo montrée aux visiteurs (PublicPhotos).
     *
     * @return array{bytes: string, width: int, height: int}
     */
    public function webPhoto(string $bytes): array
    {
        $image = $this->decode($bytes);
        [$width, $height] = $this->fit(imagesx($image), imagesy($image), self::WEB_MAX_SIDE);

        $canvas = $this->canvas($width, $height, transparent: false);
        imagecopyresampled($canvas, $image, 0, 0, 0, 0, $width, $height, imagesx($image), imagesy($image));

        // Tournée une fois réduite : une photo entière tournée doublerait la mémoire (mutualisé).
        unset($image);
        $canvas = $this->upright($canvas, $bytes);

        ob_start();
        imagewebp($canvas, null, self::WEBP_QUALITY);

        return ['bytes' => (string) ob_get_clean(), 'width' => imagesx($canvas), 'height' => imagesy($canvas)];
    }

    /**
     * Redresse une photo de téléphone (JPEG). L'extension exif est recommandée, pas exigée
     * (EnvironmentChecker) : sans elle, l'image est gardée telle quelle.
     */
    private function upright(GdImage $image, string $bytes): GdImage
    {
        if (! function_exists('exif_read_data') || ! str_starts_with($bytes, "\xFF\xD8")) {
            return $image;
        }

        $exif = @exif_read_data('data://image/jpeg;base64,'.base64_encode($bytes));
        $angle = match (is_array($exif) ? (int) ($exif['Orientation'] ?? 1) : 1) {
            3 => 180,
            6 => 270,
            8 => 90,
            default => 0,
        };
        $rotated = $angle === 0 ? $image : imagerotate($image, $angle, 0);

        return $rotated instanceof GdImage ? $rotated : $image;
    }

    /**
     * @param  list<int>  $accepted
     */
    private function decode(string $bytes, array $accepted = self::ACCEPTED): GdImage
    {
        $info = $bytes === '' ? false : @getimagesizefromstring($bytes);

        if ($info === false || ! in_array($info[2], $accepted, true)) {
            throw new InvalidArgumentException('Fichier refusé : ce n\'est pas une image acceptée.');
        }

        if ($info[0] < 1 || $info[1] < 1 || $info[0] * $info[1] > self::MAX_PIXELS) {
            throw new InvalidArgumentException('Image refusée : dimensions hors limites.');
        }

        $image = @imagecreatefromstring($bytes);

        if (! $image instanceof GdImage) {
            throw new InvalidArgumentException('Fichier refusé : image illisible.');
        }

        return $image;
    }

    /**
     * @return array{0: int, 1: int}
     */
    private function fit(int $width, int $height, int $maxSide = self::MAX_SIDE): array
    {
        $largest = max($width, $height);

        if ($largest <= $maxSide) {
            return [$width, $height];
        }

        return [
            max(1, intdiv($width * $maxSide, $largest)),
            max(1, intdiv($height * $maxSide, $largest)),
        ];
    }

    private function canvas(int $width, int $height, bool $transparent): GdImage
    {
        $canvas = imagecreatetruecolor($width, $height);

        if ($transparent) {
            imagealphablending($canvas, false);
            imagesavealpha($canvas, true);
            imagefill($canvas, 0, 0, (int) imagecolorallocatealpha($canvas, 255, 255, 255, 127));
        } else {
            imagefill($canvas, 0, 0, (int) imagecolorallocate($canvas, 255, 255, 255));
        }

        return $canvas;
    }
}
