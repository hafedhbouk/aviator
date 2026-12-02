<?php

namespace App\Filament\Resources\Vehicles\Schemas;

use App\Domain\Fleet\Actions\RecordMileage;
use App\Enums\FinancingMode;
use App\Enums\FuelType;
use App\Enums\Transmission;
use App\Filament\Forms\AmountField;
use App\Models\Agency;
use App\Models\Supplier;
use App\Models\Vehicle;
use App\Models\VehicleCategory;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Radio;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Schemas\Components\Grid;
use Filament\Schemas\Components\Group;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\View;
use Filament\Schemas\Schema;
use Illuminate\Support\HtmlString;

/**
 * Fiche véhicule (B-01, B-02, B-04), composée comme BO-Vehicule-Form : sommaire collant et
 * sections numérotées. Le statut et le kilométrage ne se saisissent pas ici (lots L4 et L5) ;
 * ils sont affichés en lecture. Le financement détaillé (leasing, crédit), l'assurance, la
 * visite et les documents se saisissent à part (Leasing et financements, onglet Documents de
 * la fiche) : écart C34.
 */
class VehicleForm
{
    /** Sections du formulaire : ancre => titre (sommaire latéral). */
    public const SECTIONS = [
        'identification' => 'Identification',
        'rattachement' => 'Rattachement',
        'acquisition' => 'Acquisition',
    ];

    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->components([
                Grid::make(['default' => 1, 'lg' => 4])->columnSpanFull()->schema([
                    View::make('filament.vehicles.form-summary')
                        ->visibleOn(['create', 'edit'])
                        ->columnSpan(['default' => 1, 'lg' => 1]),
                    Group::make([
                        self::identification(),
                        self::attachment(),
                        self::acquisition(),
                        Section::make('Historique')
                            ->description('Statuts, kilométrage et documents, du plus récent au plus ancien (B-06).')
                            ->collapsible()
                            ->schema([View::make('filament.vehicles.history')])
                            ->visibleOn('view'),
                    ])->columnSpan(['default' => 1, 'lg' => 3]),
                ]),
            ]);
    }

    private static function identification(): Section
    {
        return Section::make('1. Identification')
            ->id('identification')
            ->afterHeader(self::reference('B-01'))
            ->columns(['default' => 1, 'md' => 2, 'xl' => 3])
            ->schema([
                TextInput::make('plate_number')->label('Immatriculation')->required()->maxLength(16)
                    ->placeholder('123 TU 4567'),
                TextInput::make('vin')->label('Numéro de châssis')->required()->maxLength(32),
                TextInput::make('internal_code')->label('Identifiant interne')->required()->maxLength(16)
                    ->helperText('2 à 16 lettres, chiffres, « _ » ou « - ».'),
                TextInput::make('brand')->label('Marque')->required()->maxLength(64),
                TextInput::make('model')->label('Modèle')->required()->maxLength(64),
                Select::make('vehicle_category_id')->label('Catégorie')->required()
                    ->options(fn (?Vehicle $record): array => VehicleCategory::query()
                        ->where(fn ($query) => $query->where('is_active', true)->orWhere('id', $record?->vehicle_category_id))
                        ->orderBy('sort_order')->pluck('name', 'id')->all()),
                TextInput::make('year')->label('Année')->required()->integer()->minValue(1980)->maxValue(now()->year + 1),
                TextInput::make('color')->label('Couleur')->maxLength(32),
                Select::make('fuel')->label('Carburant')->required()->options(self::options(FuelType::cases())),
                Select::make('transmission')->label('Boîte')->required()->options(self::options(Transmission::cases())),
            ]);
    }

    private static function attachment(): Section
    {
        return Section::make('2. Rattachement et kilométrage')
            ->id('rattachement')
            ->afterHeader(self::reference('B-03 · B-04'))
            ->columns(['default' => 1, 'md' => 2, 'xl' => 3])
            ->schema([
                Select::make('agency_id')->label('Agence de rattachement')->required()
                    ->options(fn (?Vehicle $record): array => Agency::query()
                        ->where(fn ($query) => $query->where('is_active', true)->orWhere('id', $record?->agency_id))
                        ->orderBy('name')->pluck('name', 'id')->all())
                    ->helperText('À la création, le véhicule se trouve dans cette agence. Sa localisation suit ensuite ses mouvements.'),
                TextInput::make('current_agency')->label('Localisation actuelle')
                    ->formatStateUsing(fn (?Vehicle $record): string => $record?->currentAgency->name ?? '—')
                    ->disabled()->dehydrated(false)
                    ->visibleOn(['view', 'edit']),
                TextInput::make('status_label')->label('Statut')
                    ->formatStateUsing(fn (?Vehicle $record): string => $record?->status->label() ?? '—')
                    ->disabled()->dehydrated(false)
                    ->visibleOn(['view', 'edit']),
                TextInput::make('mileage_label')->label('Kilométrage')
                    ->formatStateUsing(fn (?Vehicle $record): string => $record === null ? '—' : number_format($record->mileage, 0, ',', ' ').' km')
                    ->disabled()->dehydrated(false)
                    ->visibleOn(['view', 'edit']),
                TextInput::make('initial_mileage')->label('Kilométrage à l\'entrée')
                    ->integer()->minValue(0)->maxValue(RecordMileage::MAX_MILEAGE)->suffix('km')
                    ->helperText('Facultatif : premier relevé. Il ne pourra ensuite que monter, sauf correction motivée.')
                    ->visibleOn('create'),
            ]);
    }

    private static function acquisition(): Section
    {
        return Section::make('3. Acquisition et financement')
            ->id('acquisition')
            ->afterHeader(self::reference('B-02 · B-11 · B-15'))
            ->description('Données de gestion, sans calcul d\'amortissement (B-02). Le contrat de leasing ou de crédit se saisit dans « Leasing et financements ».')
            ->columns(['default' => 1, 'md' => 2, 'xl' => 3])
            ->schema([
                DatePicker::make('acquired_on')->label('Date d\'acquisition')->maxDate(now()),
                Select::make('acquisition_supplier_id')->label('Fournisseur')
                    ->options(fn (): array => Supplier::query()->where('is_active', true)->orderBy('name')->pluck('name', 'id')->all())
                    ->searchable(),
                AmountField::make('purchase_amount')->label('Prix d\'achat'),
                Radio::make('financing_mode')->label('Mode de financement')->required()
                    ->options(self::options(FinancingMode::cases()))->default(FinancingMode::Cash->value)
                    ->inline()->columnSpanFull()
                    ->extraAttributes(['class' => 'av-radio-cards']),
                AmountField::make('initial_contribution_amount')->label('Apport initial'),
                TextInput::make('planned_holding_months')->label('Durée de détention prévue (mois)')->integer()
                    ->minValue(1)->maxValue(240)->helperText('Sert à la rentabilité (Q19).'),
                TextInput::make('fuel_tank_liters')->label('Capacité du réservoir (litres)')->integer()
                    ->minValue(1)->maxValue(300)->helperText('Sert au calcul du carburant manquant au retour (Q92) ; vide = aucun frais.'),
            ]);
    }

    private static function reference(string $reference): HtmlString
    {
        return new HtmlString('<span class="text-caption text-muted">'.e($reference).'</span>');
    }

    /**
     * @param  list<FuelType|Transmission|FinancingMode>  $cases
     * @return array<string, string>
     */
    private static function options(array $cases): array
    {
        $options = [];

        foreach ($cases as $case) {
            $options[$case->value] = $case->label();
        }

        return $options;
    }
}
