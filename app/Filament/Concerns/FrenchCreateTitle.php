<?php

declare(strict_types=1);

namespace App\Filament\Concerns;

use App\Support\Text\FrenchNoun;

/**
 * Titre d'une page de création : « Créer une agence », au lieu de « Créer Agence ».
 */
trait FrenchCreateTitle
{
    public function getTitle(): string
    {
        return FrenchNoun::create(static::getResource()::getModelLabel());
    }
}
