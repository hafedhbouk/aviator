<?php

declare(strict_types=1);

namespace App\Support\Ui;

use Filament\Support\Colors\Color;
use RuntimeException;

/**
 * Lecture des tokens du design system (resources/css/aviator-theme.css, copie exacte de
 * docs/ui/tokens/aviator-theme.css) pour les besoins du PHP : palettes du panneau Filament.
 * Aucune couleur n'est écrite dans le code : toutes viennent du fichier de tokens.
 */
final class DesignTokens
{
    public const PATH = 'css/aviator-theme.css';

    /** @var array<string, string>|null */
    private static ?array $colors = null;

    /**
     * Couleur d'un token (« lagon », « danger-50 »…), en hexadécimal.
     */
    public static function color(string $name): string
    {
        return self::colors()[$name] ?? throw new RuntimeException("Token de couleur inconnu : {$name}.");
    }

    /**
     * @return array<string, string>
     */
    public static function colors(): array
    {
        if (self::$colors !== null) {
            return self::$colors;
        }

        $css = file_get_contents(resource_path(self::PATH));

        if ($css === false || preg_match_all('/--color-([a-z0-9-]+):\s*(#[0-9A-Fa-f]{6})\s*;/', $css, $matches, PREG_SET_ORDER) === 0) {
            throw new RuntimeException('Fichier de tokens illisible : '.self::PATH);
        }

        $colors = [];
        foreach ($matches as [, $name, $hex]) {
            $colors[$name] = strtoupper($hex);
        }

        return self::$colors = $colors;
    }

    /**
     * Palettes du panneau Filament (README, « Intégration technique ») : primary = lagon,
     * tons sémantiques et gris = neutres Aviator. Filament attend 11 nuances (50 à 950) ;
     * les nuances définies par le design system remplacent celles qu'il calcule.
     *
     * @return array<string, array<int, string>>
     */
    public static function filamentColors(): array
    {
        $tone = fn (string $base): array => self::palette(self::color($base), [
            50 => self::color("{$base}-50"),
            200 => self::color("{$base}-200"),
            600 => self::color($base),
            700 => self::color("{$base}-700"),
        ]);

        return [
            'primary' => self::palette(self::color('lagon'), [
                50 => self::color('lagon-50'),
                600 => self::color('lagon'),
                700 => self::color('lagon-700'),
            ]),
            'success' => $tone('success'),
            'warning' => $tone('warning'),
            'danger' => $tone('danger'),
            'info' => $tone('info'),
            'approval' => $tone('approval'),
            'gray' => self::palette(self::color('neutral'), [
                50 => self::color('bg'),
                100 => self::color('line-soft'),
                200 => self::color('line'),
                300 => self::color('line-strong'),
                400 => self::color('icon-off'),
                500 => self::color('subtle'),
                600 => self::color('muted'),
                700 => self::color('ink-700'),
                800 => self::color('ink'),
                900 => self::color('marine'),
                950 => self::color('marine-900'),
            ]),
        ];
    }

    /**
     * @param  array<int, string>  $overrides
     * @return array<int, string>
     */
    private static function palette(string $base, array $overrides): array
    {
        $palette = Color::generatePalette($base);

        foreach ($overrides as $shade => $hex) {
            $palette[$shade] = Color::convertToOklch($hex);
        }

        return $palette;
    }
}
