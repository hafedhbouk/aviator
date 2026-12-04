<?php

declare(strict_types=1);

namespace App\Filament\Support;

use Filament\FontProviders\Contracts\FontProvider;
use Illuminate\Contracts\Support\Htmlable;
use Illuminate\Support\HtmlString;

/**
 * Polices servies par le thème lui-même (resources/css/fonts.css) : Filament n'ajoute aucun
 * lien vers un service de polices externe (docs/ui/01-fondations.md §2).
 */
final class LocalFontProvider implements FontProvider
{
    public function getHtml(string $family, ?string $url = null): Htmlable
    {
        return new HtmlString('');
    }
}
