<?php

namespace App\Filament\Resources\ApprovalRequests\Tables;

use App\Enums\ApprovalStatus;
use App\Enums\ApprovalType;
use App\Filament\Resources\ApprovalRequests\ApprovalRequestResource;
use App\Filament\Tables\StatusColumn;
use App\Models\ApprovalRequest;
use App\Support\Money\Money;
use Filament\Actions\ViewAction;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;

/**
 * Liste des demandes (P5, étape 3) : type, agence, demandeur, ancienneté ; demandes en
 * attente par défaut, les plus anciennes en tête. Aucune action de masse. Sur smartphone,
 * lignes empilées en cartes (type, document, montant, état) et ligne entière cliquable (C37).
 */
class ApprovalRequestsTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn ($query) => $query->with(['agency', 'requester']))
            ->defaultSort('created_at', 'asc')
            ->stackedOnMobile()
            ->emptyStateHeading('Aucune demande')
            ->emptyStateDescription('Aucune demande ne correspond aux filtres. Par défaut, seules les demandes en attente sont affichées.')
            ->recordUrl(fn (ApprovalRequest $record): string => ApprovalRequestResource::getUrl('view', ['record' => $record]))
            ->columns([
                TextColumn::make('type')->label('Demande')
                    ->formatStateUsing(fn (ApprovalType $state): string => $state->label()),
                TextColumn::make('payload.document_number')->label('Document'),
                TextColumn::make('amount')->label('Montant')->alignEnd()->extraAttributes(['class' => 'tabular'])
                    ->state(fn (ApprovalRequest $record): ?string => is_string($value = $record->payload['discount_amount'] ?? $record->payload['retention_amount'] ?? null)
                        ? Money::of($value)->format() : null)
                    ->placeholder('—'),
                TextColumn::make('agency.name')->label('Agence')->visibleFrom('md'),
                TextColumn::make('requester.name')->label('Demandeur')->visibleFrom('md'),
                TextColumn::make('created_at')->label('Demandée')->since()->sortable()
                    ->tooltip(fn (ApprovalRequest $record): string => $record->created_at?->timezone((string) config('app.timezone'))->format('d/m/Y H:i') ?? ''),
                StatusColumn::make('status', 'État'),
            ])
            ->filters([
                SelectFilter::make('status')->label('État')
                    ->options(collect(ApprovalStatus::cases())->mapWithKeys(fn (ApprovalStatus $s): array => [$s->value => $s->label()])->all())
                    ->default(ApprovalStatus::Pending->value),
                SelectFilter::make('type')->label('Demande')
                    ->options(collect(ApprovalType::cases())->mapWithKeys(fn (ApprovalType $t): array => [$t->value => $t->label()])->all()),
            ])
            ->recordActions([
                ViewAction::make()->label('Ouvrir'),
            ])
            ->toolbarActions([]);
    }
}
