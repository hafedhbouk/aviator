<?php

declare(strict_types=1);

namespace App\Filament\Concerns;

use Illuminate\Support\Str;

/**
 * Titres en français : majuscule au premier mot seulement (« Grilles tarifaires »),
 * au lieu de la casse de titre anglaise de Filament (« Grilles Tarifaires »).
 */
trait FrenchTitles
{
    public static function getTitleCaseModelLabel(): string
    {
        return Str::ucfirst(static::getModelLabel());
    }

    public static function getTitleCasePluralModelLabel(): string
    {
        return Str::ucfirst(static::getPluralModelLabel());
    }
}
