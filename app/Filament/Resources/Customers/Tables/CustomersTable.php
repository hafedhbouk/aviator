<?php

declare(strict_types=1);

namespace App\Filament\Resources\Customers\Tables;

use App\Domain\Crm\AddressBook;
use App\Domain\Crm\CustomerCard;
use App\Enums\CustomerSegment;
use App\Enums\CustomerType;
use App\Enums\RecommendationLevel;
use App\Filament\Resources\Customers\CustomerResource;
use App\Filament\Resources\Customers\Pages\ListCustomers;
use App\Filament\Tables\StatusColumn;
use App\Models\Agency;
use App\Models\Customer;
use App\Support\Ui\Format;
use App\Support\Ui\PresentsStatus;
use App\Support\Ui\StatusDisplay;
use App\Support\Ui\Tone;
use Carbon\CarbonImmutable;
use Closure;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Enums\FiltersLayout;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Blade;
use Illuminate\Support\HtmlString;

/**
 * Carnet d'adresses (BO-Carnet, K-03) : super admin seul. Requête, filtres et chiffres
 * de chaque ligne : App\Domain\Crm\AddressBook ; la page ListCustomers ne construit pas
 * la table pour un autre profil. Ni suppression ni action groupée ; un seul export,
 * journalisé (« Exporter en Excel »).
 */
final class CustomersTable
{
    public static function configure(Table $table): Table
    {
        $book = app(AddressBook::class);
        $filter = fn (string $key): Closure => fn (Builder $query, array $data): Builder => $book->filter($query, [$key => $data['value'] ?? null]);

        return $table
            ->query(fn (ListCustomers $livewire): Builder => $livewire->addressBookQuery())
            ->defaultPaginationPageOption(25)
            ->searchable()
            ->searchPlaceholder('Nom, téléphone, e-mail…')
            ->searchUsing(fn (Builder $query, string $search): Builder => $book->filter($query, ['search' => $search]))
            ->recordUrl(fn (Customer $record): string => CustomerResource::getUrl('view', ['record' => $record]))
            ->columns([
                TextColumn::make('client')->label('Client')->html()
                    ->state(fn (Customer $record): HtmlString => new HtmlString(Blade::render(
                        '<span class="flex items-center gap-3"><span aria-hidden="true" class="flex size-8 shrink-0 items-center justify-center rounded-pill border border-line bg-bg text-caption font-bold text-marine">{{ $initials }}</span><span class="font-semibold text-ink">{{ $name }}</span></span>',
                        ['initials' => CustomerCard::initials($record->displayName()), 'name' => $record->displayName()],
                    ))),
                TextColumn::make('type')->label('Type')->visibleFrom('2xl')
                    ->formatStateUsing(fn (CustomerType $state): string => $state->label()),
                TextColumn::make('phone')->label('Téléphone')->placeholder('—')->extraAttributes(['class' => 'av-tabular']),
                TextColumn::make('email')->label('E-mail')->placeholder('—')->visibleFrom('md')->limit(26)
                    ->tooltip(fn (Customer $record): ?string => mb_strlen((string) $record->email) > 26 ? $record->email : null),
                TextColumn::make('originAgency.name')->label('Agence')->visibleFrom('lg'),
                TextColumn::make('rentals')->label('Loc.')->alignEnd()->extraAttributes(['class' => 'av-tabular'])
                    ->state(fn (Customer $record, ListCustomers $livewire): int => $livewire->stats($record)['rentals']),
                TextColumn::make('revenue')->label('CA 12 mois')->alignEnd()->visibleFrom('xl')->extraAttributes(['class' => 'av-tabular'])
                    ->state(fn (Customer $record, ListCustomers $livewire): string => Format::money($livewire->stats($record)['revenue'])),
                StatusColumn::make('level', 'Recommandation')
                    ->state(fn (Customer $record, ListCustomers $livewire): PresentsStatus => $livewire->stats($record)['level']),
                StatusColumn::make('consent', 'Consentement')
                    ->state(fn (Customer $record, ListCustomers $livewire): PresentsStatus => self::consent($livewire->stats($record)['consent_on'])),
            ])
            ->filters([
                // Segments (K-16, D64) : liens « Voir la liste » de « Suivi clients ».
                SelectFilter::make('segment')->label('Segment')
                    ->options(collect(CustomerSegment::cases())->mapWithKeys(fn (CustomerSegment $segment): array => [$segment->value => $segment->label()])->all())
                    ->query($filter('segment')),
                SelectFilter::make('agency')->label('Agence')
                    ->options(fn (): array => Agency::query()->orderBy('name')->pluck('name', 'id')->all())
                    ->query($filter('agency_id')),
                SelectFilter::make('type')->label('Type')
                    ->options(collect(CustomerType::cases())->mapWithKeys(fn (CustomerType $type): array => [$type->value => $type->label()])->all())
                    ->query($filter('type')),
                SelectFilter::make('level')->label('Recommandation')
                    ->options(collect(RecommendationLevel::cases())->mapWithKeys(fn (RecommendationLevel $level): array => [$level->value => $level->label()])->all())
                    ->query($filter('level')),
                SelectFilter::make('consent')->label('Consentement')
                    ->options([AddressBook::CONSENT_GRANTED => 'Oui', AddressBook::CONSENT_NOT_GRANTED => 'Non'])
                    ->query($filter('consent')),
            ], layout: FiltersLayout::AboveContent)
            // Filtres appliqués dès le choix, sur une rangée (BO-Carnet).
            ->deferFilters(false)
            ->filtersFormColumns(['default' => 1, 'md' => 3, 'xl' => 5])
            ->emptyStateHeading('Aucun client')
            ->emptyStateDescription('Aucun client ne correspond à ces filtres.');
    }

    /**
     * Consentement aux messages commerciaux (K-07) : « oui · 03/2025 » ou « non ».
     */
    private static function consent(?CarbonImmutable $on): PresentsStatus
    {
        return $on !== null
            ? new StatusDisplay('oui · '.$on->timezone((string) config('app.timezone'))->format('m/Y'), '●', Tone::Success)
            : new StatusDisplay('non', '○', Tone::Neutral);
    }
}
