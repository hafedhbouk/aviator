<?php

declare(strict_types=1);

namespace App\Filament\Support;

use App\Support\Ui\DesignTokens;
use Filament\AvatarProviders\Contracts\AvatarProvider;
use Filament\Facades\Filament;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Database\Eloquent\Model;

/**
 * Avatar par défaut du back-office : initiales dessinées sur place (image SVG en ligne),
 * aux couleurs des initiales de BO-Users (marine, surface).
 *
 * Remplace le fournisseur de Filament, qui demandait l'image à ui-avatars.com : le nom de
 * l'utilisateur partait vers un service étranger à chaque page (revue de sécurité de la
 * phase 9, D93 ; aucune donnée hors de Tunisie).
 */
final class InitialsAvatarProvider implements AvatarProvider
{
    public function get(Model|Authenticatable $record): string
    {
        $initials = collect(preg_split('/\s+/u', trim(Filament::getNameForDefaultAvatar($record))) ?: [])
            ->map(fn (string $part): string => (string) preg_replace('/^[^\p{L}\p{N}]+/u', '', $part))
            ->filter()->take(2)
            ->map(fn (string $part): string => mb_strtoupper(mb_substr($part, 0, 1)))
            ->implode('');

        $svg = sprintf(
            '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 64 64"><rect width="64" height="64" fill="%s"/>'
            .'<text x="32" y="32" dy=".35em" text-anchor="middle" font-family="Inter, sans-serif" font-size="26" font-weight="600" fill="%s">%s</text></svg>',
            DesignTokens::color('marine'),
            DesignTokens::color('surface'),
            htmlspecialchars($initials, ENT_XML1 | ENT_QUOTES, 'UTF-8'),
        );

        return 'data:image/svg+xml;base64,'.base64_encode($svg);
    }
}
