<?php

declare(strict_types=1);

namespace App\Filament\Tables;

use App\Support\Ui\PresentsStatus;
use Closure;
use Filament\Tables\Columns\TextColumn;
use Illuminate\Support\Facades\Blade;
use Illuminate\Support\HtmlString;

/**
 * Colonne de statut des tableaux (docs/ui/04-tableaux-graphiques §1) : <x-av.badge>,
 * toujours glyphe + libellé, à partir d'un enum ou d'un état dérivé (PresentsStatus).
 * La vue ne traduit jamais un statut elle-même.
 */
final class StatusColumn
{
    /**
     * @param  (Closure(mixed): ?PresentsStatus)|null  $using  état affiché calculé à partir de la ligne (état dérivé)
     */
    public static function make(string $name, string $label = 'Statut', ?Closure $using = null): TextColumn
    {
        return TextColumn::make($name)
            ->label($label)
            ->html()
            ->state(fn (mixed $record): mixed => $using !== null ? $using($record) : data_get($record, $name))
            ->formatStateUsing(fn (mixed $state): HtmlString|string => $state instanceof PresentsStatus
                ? new HtmlString(Blade::render('<x-av.badge :status="$status" />', ['status' => $state]))
                : e((string) $state));
    }
}
