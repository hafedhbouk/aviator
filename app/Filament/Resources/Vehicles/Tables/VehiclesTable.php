<?php

namespace App\Filament\Resources\Vehicles\Tables;

use App\Enums\VehicleDocumentType;
use App\Enums\VehicleStatus;
use App\Filament\Tables\StatusColumn;
use App\Filament\Tables\VehicleColumn;
use App\Models\Agency;
use App\Models\Vehicle;
use App\Models\VehicleCategory;
use App\Models\VehicleDocument;
use App\Support\Ui\Format;
use App\Support\Ui\PresentsStatus;
use App\Support\Ui\StatusDisplay;
use App\Support\Ui\Tone;
use Carbon\CarbonImmutable;
use Filament\Actions\EditAction;
use Filament\Actions\ViewAction;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;

/**
 * Liste des véhicules (BO-Parc-Liste) : aucune suppression, ni à l'unité ni en masse ; aucun
 * export (C7). Statut dérivé des opérations (5.1), jamais modifiable dans la liste.
 * Échéances : ▲ sous 30 jours, ! échue (le véhicule ne peut pas partir en location).
 */
class VehiclesTable
{
    public const DUE_SOON_DAYS = 30;

    public static function configure(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn ($query) => $query->with(['category', 'agency', 'currentAgency', 'documents']))
            ->defaultSort('plate_number')
            ->defaultPaginationPageOption(25)
            ->columns([
                VehicleColumn::make('vehicle')
                    ->viewData(['mobileStatus' => true])
                    ->searchable(['plate_number', 'internal_code', 'brand', 'model', 'vin'])
                    ->sortable(['plate_number']),
                TextColumn::make('category.name')->label('Catégorie')->visibleFrom('xl'),
                TextColumn::make('agency.name')->label('Agence')->visibleFrom('md')
                    ->description(fn (Vehicle $record): ?string => $record->current_agency_id !== $record->agency_id && $record->currentAgency !== null
                        ? 'actuellement à '.$record->currentAgency->name : null),
                TextColumn::make('mileage')->label('Kilométrage')->alignEnd()->sortable()->visibleFrom('xl')
                    ->formatStateUsing(fn (?int $state): string => Format::km($state))
                    ->extraAttributes(['class' => 'av-tabular']),
                StatusColumn::make('status')->visibleFrom('md'),
                StatusColumn::make('insurance', 'Assurance', fn (Vehicle $record): PresentsStatus => self::due($record, VehicleDocumentType::Insurance))->visibleFrom('md'),
                StatusColumn::make('technical_inspection', 'Visite technique', fn (Vehicle $record): PresentsStatus => self::due($record, VehicleDocumentType::TechnicalInspection))->visibleFrom('md'),
            ])
            ->filters([
                SelectFilter::make('vehicle_category_id')->label('Catégorie')
                    ->options(fn (): array => VehicleCategory::query()->orderBy('sort_order')->pluck('name', 'id')->all()),
                SelectFilter::make('agency_id')->label('Agence')
                    ->options(fn (): array => Agency::query()->orderBy('name')->pluck('name', 'id')->all()),
                SelectFilter::make('status')->label('Statut')
                    ->options(collect(VehicleStatus::cases())->mapWithKeys(fn (VehicleStatus $s): array => [$s->value => $s->label()])->all()),
            ])
            // Smartphone (J-09) : la ligne ouvre la fiche ; les boutons d'icône masqués laissent
            // la place au statut, sans défilement horizontal.
            ->recordActions([
                ViewAction::make()->iconButton()->extraAttributes(['class' => 'max-md:hidden']),
                EditAction::make()->iconButton()->extraAttributes(['class' => 'max-md:hidden']),
            ])
            ->toolbarActions([]);
    }

    /**
     * Échéance du document le plus lointain d'un type : date, ▲ sous 30 jours, ! échue.
     */
    private static function due(Vehicle $vehicle, VehicleDocumentType $type): PresentsStatus
    {
        $until = $vehicle->documents
            ->filter(fn (VehicleDocument $document): bool => $document->type === $type && $document->valid_until !== null)
            ->max('valid_until');

        if (! $until instanceof CarbonImmutable) {
            return new StatusDisplay('Non renseignée', '○', Tone::Neutral);
        }

        $today = CarbonImmutable::now((string) config('app.timezone'))->startOfDay();
        $label = Format::date($until);

        return match (true) {
            $until->lessThan($today) => new StatusDisplay('Échue le '.$label, '!', Tone::Danger),
            $until->lessThanOrEqualTo($today->addDays(self::DUE_SOON_DAYS)) => new StatusDisplay($label, '▲', Tone::Warning),
            default => new StatusDisplay($label, '●', Tone::Success),
        };
    }
}
