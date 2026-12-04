<?php

declare(strict_types=1);

namespace App\Filament\Resources\Vehicles\Schemas;

use App\Enums\VehicleDocumentType;
use App\Models\Vehicle;
use App\Models\VehicleDocument;
use App\Support\Money\Money;
use App\Support\Ui\Format;
use Carbon\CarbonImmutable;
use Filament\Infolists\Components\TextEntry;
use Filament\Schemas\Components\Grid;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\View;
use Filament\Schemas\Schema;

/**
 * Synthèse de la fiche véhicule (BO-Vehicule-Fiche, onglet Synthèse) : cartes « libellé →
 * valeur » avec la référence du cahier (B-01, B-05, B-02, B-03), puis l'historique (B-06).
 * Lecture seule : mêmes données que le formulaire, aucune règle ici. Les cartes
 * « Financement en cours » et « Rentabilité · 12 mois » dépendent des phases 8 et 9.
 */
class VehicleInfolist
{
    public static function configure(Schema $schema): Schema
    {
        $money = fn (?Money $state): string => Format::money($state);

        return $schema->components([
            Grid::make(['default' => 1, 'md' => 2, 'xl' => 3])->columnSpanFull()->schema([
                Section::make('Identification')->afterHeader([self::ref('B-01')])->schema([
                    TextEntry::make('internal_code')->label('Identifiant interne')->inlineLabel(),
                    TextEntry::make('vin')->label('Numéro de châssis')->inlineLabel(),
                    TextEntry::make('model')->label('Marque, modèle')->inlineLabel()
                        ->state(fn (Vehicle $record): string => trim("{$record->brand} {$record->model}")),
                    TextEntry::make('fuel')->label('Carburant, boîte')->inlineLabel()
                        ->state(fn (Vehicle $record): string => $record->fuel->label().' · '.$record->transmission->label()),
                    TextEntry::make('color')->label('Couleur')->inlineLabel()->placeholder('—'),
                ]),
                Section::make('Assurance et visite technique')->afterHeader([self::ref('B-05')])->schema([
                    TextEntry::make('insurance')->label('Échéance assurance')->inlineLabel()
                        ->state(fn (Vehicle $record): string => self::due($record, VehicleDocumentType::Insurance)),
                    TextEntry::make('technical_inspection')->label('Échéance visite')->inlineLabel()
                        ->state(fn (Vehicle $record): string => self::due($record, VehicleDocumentType::TechnicalInspection)),
                    TextEntry::make('road_tax')->label('Échéance vignette')->inlineLabel()
                        ->state(fn (Vehicle $record): string => self::due($record, VehicleDocumentType::RoadTax)),
                ]),
                Section::make('Acquisition')->afterHeader([self::ref('B-02')])->schema([
                    TextEntry::make('acquired_on')->label('Date')->inlineLabel()
                        ->formatStateUsing(fn (?CarbonImmutable $state): string => Format::date($state))->placeholder('—'),
                    TextEntry::make('acquisitionSupplier.name')->label('Fournisseur')->inlineLabel()->placeholder('—'),
                    TextEntry::make('purchase_amount')->label('Prix d’achat')->inlineLabel()->formatStateUsing($money)->placeholder('—'),
                    TextEntry::make('financing_mode')->label('Mode de financement')->inlineLabel()
                        ->formatStateUsing(fn (mixed $state): string => is_object($state) && method_exists($state, 'label') ? $state->label() : '—'),
                    TextEntry::make('initial_contribution_amount')->label('Apport initial')->inlineLabel()->formatStateUsing($money)->placeholder('—'),
                ]),
                Section::make('Kilométrage')->afterHeader([self::ref('B-03')])->schema([
                    TextEntry::make('mileage')->label('Kilométrage actuel')->inlineLabel()
                        ->formatStateUsing(fn (?int $state): string => Format::km($state)),
                    TextEntry::make('fuel_tank_liters')->label('Réservoir')->inlineLabel()
                        ->formatStateUsing(fn (?int $state): string => $state === null ? '—' : $state.' L')->placeholder('—'),
                    TextEntry::make('planned_holding_months')->label('Détention prévue')->inlineLabel()
                        ->formatStateUsing(fn (?int $state): string => $state === null ? '—' : $state.' mois')->placeholder('—'),
                ]),
            ]),
            Section::make('Historique')->columnSpanFull()
                ->description('Statuts, kilométrage et documents, du plus récent au plus ancien (B-06).')
                ->collapsible()
                ->schema([View::make('filament.vehicles.history')]),
        ]);
    }

    private static function ref(string $reference): TextEntry
    {
        return TextEntry::make('ref_'.$reference)->hiddenLabel()->state($reference)
            ->extraAttributes(['class' => 'text-caption text-muted']);
    }

    /**
     * Échéance du document le plus lointain d'un type, avec le délai restant.
     */
    private static function due(Vehicle $vehicle, VehicleDocumentType $type): string
    {
        $until = $vehicle->documents
            ->filter(fn (VehicleDocument $document): bool => $document->type === $type && $document->valid_until !== null)
            ->max('valid_until');

        if (! $until instanceof CarbonImmutable) {
            return 'Non renseignée';
        }

        $days = (int) CarbonImmutable::now((string) config('app.timezone'))->startOfDay()->diffInDays($until, false);

        return Format::date($until).($days < 0 ? ' · échue' : ' · dans '.$days.' j');
    }
}
