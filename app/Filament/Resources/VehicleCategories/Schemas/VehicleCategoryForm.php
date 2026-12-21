<?php

namespace App\Filament\Resources\VehicleCategories\Schemas;

use App\Domain\Setup\Actions\SaveVehicleCategory;
use App\Enums\FuelType;
use App\Enums\Transmission;
use App\Filament\Forms\AmountField;
use App\Settings\ReservationSettings;
use App\Support\Files\PublicFiles;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TagsInput;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;

/**
 * Formulaire d'une catégorie. Les surcharges vides reprennent la valeur générale
 * (indiquée dans l'aide) ou restent « non fixées ».
 */
class VehicleCategoryForm
{
    public static function configure(Schema $schema): Schema
    {
        $settings = app(ReservationSettings::class);

        return $schema
            ->components([
                Section::make('Catégorie')
                    ->columns(2)
                    ->schema([
                        TextInput::make('code')->label('Code')->required()->maxLength(16)
                            ->regex('/^[A-Za-z0-9_-]{2,16}$/')
                            ->helperText('2 à 16 lettres, chiffres, « _ » ou « - ».'),
                        TextInput::make('name')->label('Nom')->required()->maxLength(100)
                            ->placeholder('Citadine, berline, SUV, utilitaire…'),
                        Textarea::make('description')->label('Description')->rows(2)->maxLength(2000)->columnSpanFull(),
                        TextInput::make('sort_order')->label("Ordre d'affichage")->integer()->default(0),
                        Toggle::make('is_active')->label('Active')->default(true)
                            ->helperText('Une catégorie ne se supprime pas : elle se désactive.'),
                    ]),
                Section::make('Catalogue en ligne')
                    ->description('Affiché aux clients sur l\'espace client. Sans photo, une illustration neutre '
                        .'de la catégorie est affichée ; sans équipement, aucun n\'est affiché.')
                    ->columns(2)
                    ->schema([
                        self::photoUpload('photo_path')
                            ->label('Photo')
                            ->helperText('PNG, JPEG ou WebP, 2 Mo au plus, format paysage (16:10).')
                            ->columnSpanFull(),
                        TextInput::make('example_models')->label('Exemples de modèles')->maxLength(190)
                            ->placeholder('Renault Clio, Hyundai i10')
                            ->helperText('Affiché suivi de « ou similaire ».'),
                        TagsInput::make('equipment')->label('Équipements')
                            ->placeholder('Climatisation, 5 places…')
                            ->helperText('Au plus '.SaveVehicleCategory::MAX_EQUIPMENT.' libellés de 40 caractères.'),
                        Textarea::make('public_description')->label('Présentation')->rows(2)->maxLength(500)
                            ->columnSpanFull(),
                        TextInput::make('public_badge')->label('Mention')->maxLength(40)
                            ->placeholder('La plus demandée')
                            ->helperText('Facultative, affichée sur la photo de la catégorie.'),
                        Repeater::make('gallery')
                            ->label('Galerie de modèles')
                            ->helperText('Au plus '.SaveVehicleCategory::MAX_GALLERY.' photos, chacune avec le nom du modèle ; '
                                .'le site précise « ou similaire ». Utilisez seulement des photos dont Aviator a le droit d\'usage.')
                            ->schema([
                                self::photoUpload('path')->label('Photo')->required(),
                                TextInput::make('model')->label('Modèle')->required()->maxLength(60)->placeholder('Renault Clio'),
                            ])
                            ->columns(2)
                            ->maxItems(SaveVehicleCategory::MAX_GALLERY)
                            ->reorderable()
                            ->addActionLabel('Ajouter une photo')
                            ->defaultItems(0)
                            ->columnSpanFull(),
                    ]),
                Section::make('Caractéristiques')
                    ->description('Pictogrammes et filtres de la page « Nos véhicules ». Une valeur vide n\'est pas affichée, '
                        .'et la catégorie n\'apparaît alors dans aucun filtre de cette valeur.')
                    ->columns(3)
                    ->schema([
                        TextInput::make('seats')->label('Places')->integer()->minValue(1)->maxValue(60),
                        TextInput::make('luggage')->label('Grandes valises')->integer()->minValue(0)->maxValue(20),
                        TextInput::make('doors')->label('Portes')->integer()->minValue(1)->maxValue(9),
                        Select::make('transmission')->label('Boîte de vitesses')
                            ->options(collect(Transmission::cases())->mapWithKeys(fn (Transmission $case): array => [$case->value => $case->label()])->all()),
                        Select::make('fuel_type')->label('Carburant')
                            ->options(collect(FuelType::cases())->mapWithKeys(fn (FuelType $case): array => [$case->value => $case->label()])->all()),
                        Select::make('air_conditioning')->label('Climatisation')
                            ->options(['1' => 'Oui', '0' => 'Non']),
                    ]),
                Section::make('Conducteur et préparation')
                    ->description('Vide = valeur générale des règles de réservation.')
                    ->columns(3)
                    ->schema([
                        TextInput::make('min_driver_age')->label('Âge minimum (ans)')->integer()
                            ->minValue(18)->maxValue(99)
                            ->placeholder((string) $settings->min_driver_age)
                            ->helperText("Général : {$settings->min_driver_age} ans."),
                        TextInput::make('min_license_years')->label('Ancienneté du permis (ans)')->integer()
                            ->minValue(0)->maxValue(60)
                            ->placeholder((string) $settings->min_license_years)
                            ->helperText("Général : {$settings->min_license_years} ans."),
                        TextInput::make('preparation_buffer_minutes')->label('Délai de préparation (min)')->integer()
                            ->minValue(0)->maxValue(1440)
                            ->placeholder((string) $settings->preparation_buffer_minutes)
                            ->helperText("Général : {$settings->preparation_buffer_minutes} min."),
                    ]),
                Section::make('Caution, kilométrage et franchise')
                    ->description('Vide = non fixé : caution saisie à chaque contrat, kilométrage illimité, '
                        .'franchise sans plafond.')
                    ->columns(2)
                    ->schema([
                        AmountField::make('deposit_amount')->label('Caution'),
                        AmountField::make('insurance_excess_amount')->label('Franchise'),
                        TextInput::make('included_km_per_day')->label('Kilométrage inclus (km par jour)')->integer()
                            ->minValue(1)->placeholder('Illimité'),
                        AmountField::make('extra_km_amount')->label('Prix du km supplémentaire'),
                        AmountField::make('late_hour_amount')->label('Tarif horaire du retard')
                            ->helperText('Seulement si le retard est facturé à l\'heure ; vide sinon.'),
                    ]),
            ]);
    }

    private static function photoUpload(string $name): FileUpload
    {
        return FileUpload::make($name)
            ->image()
            ->acceptedFileTypes(array_values(array_unique(PublicFiles::TYPES)))
            ->maxSize(2048)
            ->disk(PublicFiles::DISK)
            ->directory(PublicFiles::CATEGORY_DIRECTORY)
            ->visibility('private')
            // Aperçu par la route publique (D21) : le disque privé n'a pas d'URL.
            ->getUploadedFileUsing(fn (string $file): ?array => self::uploadedPhoto($file));
    }

    /**
     * @return array{name: string, size: int, type: string|null, url: string|null}|null
     */
    private static function uploadedPhoto(string $file): ?array
    {
        if (! PublicFiles::hasAllowedShape($file)) {
            return null;
        }

        return [
            'name' => basename($file),
            'size' => 0,
            'type' => PublicFiles::contentType($file),
            'url' => PublicFiles::isListed($file) ? PublicFiles::url($file) : null,
        ];
    }
}
