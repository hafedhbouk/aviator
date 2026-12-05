<?php

declare(strict_types=1);

namespace App\Filament\Resources\CustomerRecommendations;

use App\Domain\Crm\CustomerRecordAccess;
use App\Domain\Crm\RecommendationBoard;
use App\Domain\Crm\RecommendationReasons;
use App\Enums\RecommendationLevel;
use App\Filament\Concerns\FrenchTitles;
use App\Filament\Resources\CustomerRecommendations\Pages\ListCustomerRecommendations;
use App\Filament\Resources\Customers\CustomerResource;
use App\Filament\Tables\StatusColumn;
use App\Models\Agency;
use App\Models\Customer;
use App\Models\CustomerRecommendation;
use App\Models\User;
use App\Support\Ui\Format;
use Filament\Resources\Resource;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Enums\FiltersLayout;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;

/**
 * Recommandations et liste noire (BO-Recos, K-08 à K-11, RG-15, RG-16) : lecture pour
 * tous les profils (policy), décisions du super admin (RecommendationDecisions). Aucune
 * saisie ici : une recommandation se saisit depuis la fiche du client (accès D60).
 *
 * Pas de recherche sur le nom du client (RG-14 : on ne parcourt pas les clients), hors de
 * la recherche globale ; le nom ne mène à la fiche que si l'utilisateur peut l'ouvrir.
 */
class CustomerRecommendationResource extends Resource
{
    use FrenchTitles;

    protected static ?string $model = CustomerRecommendation::class;

    protected static ?string $modelLabel = 'recommandation';

    protected static ?string $pluralModelLabel = 'recommandations';

    protected static ?string $slug = 'recommandations';

    protected static bool $shouldRegisterNavigation = false;

    protected static bool $isGloballySearchable = false;

    public static function table(Table $table): Table
    {
        $reasons = app(RecommendationReasons::class);

        return $table
            ->query(fn () => app(RecommendationBoard::class)->latest())
            ->heading('Dernières recommandations · 4 agences')
            ->description('historique en ajout seul (RG-16)')
            ->columns([
                StatusColumn::make('level', 'Niveau'),
                TextColumn::make('customer_name')->label('Client')->weight('semibold')
                    ->state(fn (CustomerRecommendation $record): string => $record->customer->displayName())
                    ->url(fn (CustomerRecommendation $record): ?string => self::canOpen($record->customer)
                        ? CustomerResource::getUrl('view', ['record' => $record->customer_id]) : null),
                TextColumn::make('reason')->label('Motif')->wrap()->visibleFrom('md')
                    ->state(fn (CustomerRecommendation $record): string => $reasons->describe($record->reason_code, $record->comment)),
                TextColumn::make('created_at')->label('Date · agence')->alignEnd()->visibleFrom('lg')->extraAttributes(['class' => 'tabular'])
                    ->state(fn (CustomerRecommendation $record): string => collect([Format::date($record->created_at), $record->agency?->name])->filter()->implode(' · ')),
            ])
            ->filters([
                SelectFilter::make('level')->label('Niveau')
                    ->options(collect(RecommendationLevel::cases())->mapWithKeys(fn (RecommendationLevel $level): array => [$level->value => $level->label()])->all()),
                SelectFilter::make('agency_id')->label('Agence')
                    ->options(fn (): array => Agency::query()->orderBy('name')->pluck('name', 'id')->all()),
            ], layout: FiltersLayout::AboveContent)
            ->deferFilters(false)
            ->defaultPaginationPageOption(10)
            ->paginationPageOptions([10, 25, 50])
            ->emptyStateHeading('Aucune recommandation')
            ->emptyStateDescription('Les recommandations se saisissent depuis la fiche d\'un client.');
    }

    /**
     * Le nom mène à la fiche si l'utilisateur peut l'ouvrir (D60), sans journaliser de refus
     * pour chaque ligne affichée.
     */
    public static function canOpen(Customer $customer): bool
    {
        $user = auth()->user();

        return $user instanceof User && app(CustomerRecordAccess::class)->canOpen($user, $customer);
    }

    public static function getPages(): array
    {
        return [
            'index' => ListCustomerRecommendations::route('/'),
        ];
    }
}
