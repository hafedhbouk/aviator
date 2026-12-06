<?php

declare(strict_types=1);

namespace App\Support\Ui;

use App\Models\Vehicle;
use App\Models\VehicleCategory;
use Illuminate\Support\Str;

/**
 * Données de x-av.vehicle-image (docs/ui/02-composants.md §5) : illustration de repli de la
 * catégorie, dans la couleur de la fiche. La catégorie n'a pas de type d'illustration et la
 * couleur est un texte libre (décision C9) : correspondance par mots-clés, isolée ici.
 * Les teintes sont des données de carrosserie (01-fondations §1.6), reprises de la planche
 * DS-Images, section 06 ; elles ne sont pas des tokens d'interface.
 * TODO(UI-C9) : type d'illustration par catégorie et couleur en liste fermée, à décider.
 */
final class VehicleIllustration
{
    public const DEFAULT_COLOR = '#8C959D';

    /** @var array<string, string> couleur saisie (sans accents, minuscules) → teinte */
    private const COLORS = [
        'bleu nuit' => '#3A4A6B',
        'blanc' => '#E9ECEE',
        'noir' => '#2B2F36',
        'bleu' => '#2E5A88',
        'rouge' => '#B23A32',
        'gris' => '#8C959D',
    ];

    /** @var array<string, string> mot-clé de la catégorie → illustration */
    private const KINDS = [
        'utilitaire' => 'utilitaire',
        'suv' => 'suv',
        '4x4' => 'suv',
        'berline' => 'berline',
        'citadine' => 'citadine',
    ];

    public static function kind(?string $categoryName): string
    {
        $name = Str::lower(Str::ascii((string) $categoryName));

        foreach (self::KINDS as $keyword => $kind) {
            if (str_contains($name, $keyword)) {
                return $kind;
            }
        }

        return 'citadine';
    }

    public static function color(?string $color): string
    {
        $name = Str::lower(Str::ascii(trim((string) $color)));

        foreach (self::COLORS as $keyword => $hex) {
            if ($name !== '' && str_contains($name, $keyword)) {
                return $hex;
            }
        }

        return self::DEFAULT_COLOR;
    }

    /**
     * Illustration d'une catégorie (statistiques I-13), dans la teinte neutre.
     *
     * @return array{kind: string, color: string, alt: string}
     */
    public static function forCategory(VehicleCategory $category): array
    {
        return ['kind' => self::kind($category->name), 'color' => self::DEFAULT_COLOR, 'alt' => 'Catégorie '.$category->name];
    }

    /**
     * @return array{kind: string, color: string, alt: string}
     */
    public static function for(Vehicle $vehicle): array
    {
        return [
            'kind' => self::kind($vehicle->category?->name),
            'color' => self::color($vehicle->color),
            'alt' => trim("{$vehicle->brand} {$vehicle->model}, {$vehicle->plate_number}"),
        ];
    }
}
