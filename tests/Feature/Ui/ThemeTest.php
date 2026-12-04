<?php

use App\Support\Ui\DesignTokens;
use Filament\Facades\Filament;
use Filament\Support\Colors\Color;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

/*
 * Lot UI-1 de la mise à niveau de l'interface (docs/ui/ecarts-phases-2-6.md, §6) :
 * thème du panneau, tokens, polices auto-hébergées, logo sur marine-900.
 */

it('utilise une copie exacte des tokens validés du dossier UI', function (): void {
    expect(file_get_contents(resource_path(DesignTokens::PATH)))
        ->toBe(file_get_contents(base_path('docs/ui/tokens/aviator-theme.css')));
});

it('lit les couleurs dans le fichier de tokens', function (): void {
    expect(DesignTokens::color('lagon'))->toBe('#0B7A84')
        ->and(DesignTokens::color('marine-900'))->toBe('#0C2238')
        ->and(fn () => DesignTokens::color('inconnu'))->toThrow(RuntimeException::class);
});

it('donne au panneau les couleurs du design system', function (): void {
    $colors = Filament::getPanel('admin')->getColors();

    expect($colors['primary'][600])->toBe(Color::convertToOklch(DesignTokens::color('lagon')))
        ->and($colors['primary'][700])->toBe(Color::convertToOklch(DesignTokens::color('lagon-700')))
        ->and($colors['danger'][600])->toBe(Color::convertToOklch(DesignTokens::color('danger')))
        ->and($colors['approval'][50])->toBe(Color::convertToOklch(DesignTokens::color('approval-50')))
        ->and($colors['gray'][950])->toBe(Color::convertToOklch(DesignTokens::color('marine-900')));
});

it('affiche la connexion avec le logo, sans police externe ni mode sombre', function (): void {
    $this->get('/admin/login')
        ->assertOk()
        ->assertSee('images/aviator/logo-transparent.svg', false)
        ->assertSee('alt="Aviator Rent Car"', false)
        ->assertDontSee('fonts.bunny.net', false)
        ->assertDontSee('fonts.googleapis.com', false);

    expect(Filament::getPanel('admin')->hasDarkMode())->toBeFalse();
});

it('déclare les polices Inter et Manrope sur des fichiers du dépôt', function (): void {
    $css = file_get_contents(resource_path('css/fonts.css'));

    expect($css)->toContain("font-family: 'Inter'")
        ->and($css)->toContain("font-family: 'Manrope'")
        ->and($css)->not->toContain('http');

    preg_match_all("/url\('([^']+)'\)/", $css, $matches);

    expect($matches[1])->toHaveCount(4);

    foreach ($matches[1] as $relative) {
        expect(file_exists(resource_path('css/'.$relative)))->toBeTrue();
    }
});
