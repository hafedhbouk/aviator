<?php

declare(strict_types=1);

namespace App\Filament\Tables;

use App\Support\Ui\PresentsStatus;
use BackedEnum;
use Filament\Schemas\Components\Tabs\Tab;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/**
 * Pastilles de statut au-dessus d'une liste (docs/ui/04-tableaux-graphiques §1, point 2) :
 * « Tous 42 · ● Disponible 18 … », filtres rapides avec compteur, une seule active.
 * Les compteurs suivent la portée de l'utilisateur (requête de la ressource).
 */
final class StatusTabs
{
    /**
     * @param  Builder<Model>  $query  requête de la liste (portée comprise)
     * @param  list<BackedEnum&PresentsStatus>  $statuses
     * @return array<string, Tab>
     */
    public static function make(Builder $query, string $column, array $statuses, string $allLabel = 'Tous'): array
    {
        $counts = (clone $query)->toBase()->getCountForPagination() === 0
            ? []
            : (clone $query)->get([$column])->countBy(fn ($row): string => (string) ($row->{$column} instanceof BackedEnum ? $row->{$column}->value : $row->{$column}))->all();

        $tabs = ['all' => Tab::make($allLabel)->badge(array_sum($counts))];

        foreach ($statuses as $status) {
            $tabs[(string) $status->value] = Tab::make($status->glyph().' '.$status->label())
                ->badge($counts[(string) $status->value] ?? 0)
                ->modifyQueryUsing(fn (Builder $builder): Builder => $builder->where($column, $status->value));
        }

        return $tabs;
    }
}
