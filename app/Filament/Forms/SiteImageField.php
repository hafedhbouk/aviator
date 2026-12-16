<?php

declare(strict_types=1);

namespace App\Filament\Forms;

use App\Support\Files\PublicFiles;
use Filament\Forms\Components\FileUpload;

/**
 * Image du site public (D127) : déposée sur le disque privé, contrôlée de nouveau à
 * l'enregistrement (SiteImages). L'aperçu passe par la route du super admin : le disque
 * privé n'a pas d'URL et une image de brouillon n'est pas publique.
 */
final class SiteImageField
{
    public static function make(string $name): FileUpload
    {
        return FileUpload::make($name)
            ->label('Image')
            ->image()
            ->acceptedFileTypes(array_values(array_unique(PublicFiles::TYPES)))
            ->maxSize(2048)
            ->disk(PublicFiles::DISK)
            ->directory(PublicFiles::SITE_DIRECTORY)
            ->visibility('private')
            ->getUploadedFileUsing(fn (string $file): ?array => PublicFiles::hasAllowedShape($file) ? [
                'name' => basename($file),
                'size' => 0,
                'type' => PublicFiles::contentType($file),
                'url' => route('filament.admin.site.preview.image', ['path' => $file]),
            ] : null)
            ->helperText('Facultative. PNG, JPEG ou WebP, 2 Mo au plus, format paysage. Utilisez seulement des photos dont Aviator a les droits.');
    }
}
