<?php

declare(strict_types=1);

namespace App\Filament;

use App\Support\Text\FrenchNoun;
use Filament\Actions\CreateAction;
use Filament\Actions\EditAction;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;

/**
 * Textes génériques de Filament accordés en français, pour tout le panneau. Un libellé donné
 * par une ressource ou une action garde la priorité.
 *
 * Les textes sans accord (« Création enregistrée ») sont dans lang/vendor/filament-*.
 */
final class FrenchTexts
{
    public static function register(): void
    {
        CreateAction::configureUsing(fn (CreateAction $action): CreateAction => $action
            ->modalHeading(fn (CreateAction $action): string => FrenchNoun::create((string) $action->getModelLabel())));

        // Un enregistrement sans titre propre porte le libellé de sa ressource (« Modifier mode de paiement »).
        EditAction::configureUsing(fn (EditAction $action): EditAction => $action
            ->modalHeading(function (EditAction $action): string {
                $label = (string) $action->getModelLabel();
                $title = (string) $action->getRecordTitle();

                return mb_strtolower($title) === mb_strtolower($label) ? FrenchNoun::edit($label) : "Modifier {$title}";
            }));

        Table::configureUsing(fn (Table $table): Table => $table
            ->emptyStateHeading(fn (Table $table): string => FrenchNoun::none($table->getModelLabel()))
            ->emptyStateDescription(fn (Table $table): ?string => $table->hasAction('create')
                ? FrenchNoun::create($table->getModelLabel()).' pour commencer.'
                : null));

        // « État : En attente » : Filament colle le deux-points au libellé du filtre.
        SelectFilter::configureUsing(fn (SelectFilter $filter): SelectFilter => $filter
            ->indicator(fn (SelectFilter $filter): string => $filter->getLabel()."\u{A0}"));
    }
}
