<?php

use App\Http\Controllers\PwaController;
use App\Support\Authorization\Role;
use App\Support\Ui\DesignTokens;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

/*
 * Phase 9, lot L0 : application installable (J-11, D85). Manifeste, service worker et page
 * « Hors connexion » publics et sans donnée ; balises d'installation dans chaque page du
 * back-office ; clé publique VAPID exposée seulement si les clés sont configurées.
 */

it('sert un manifeste installable limité au back-office, aux couleurs des tokens', function () {
    $response = $this->get('/admin/manifest.webmanifest')->assertOk();

    expect($response->headers->get('Content-Type'))->toStartWith('application/manifest+json');

    $manifest = $response->json();
    expect($manifest['scope'])->toBe(PwaController::SCOPE)
        ->and($manifest['start_url'])->toStartWith($manifest['scope'])
        ->and($manifest['display'])->toBe('standalone')
        ->and($manifest['lang'])->toBe('fr')
        ->and($manifest['theme_color'])->toBe(DesignTokens::color('marine-900'))
        ->and(collect($manifest['icons'])->pluck('sizes')->all())->toContain('192x192', '512x512')
        ->and(collect($manifest['icons'])->pluck('purpose')->all())->toContain('maskable');

    foreach ($manifest['icons'] as $icon) {
        $path = public_path(ltrim((string) parse_url($icon['src'], PHP_URL_PATH), '/'));
        expect(is_file($path))->toBeTrue()
            ->and(getimagesize($path)[0].'x'.getimagesize($path)[1])->toBe($icon['sizes']);
    }
});

it('sert le service worker sans cache, autorisé sur tout le back-office', function () {
    $response = $this->get('/admin/sw.js')->assertOk();

    expect($response->headers->get('Content-Type'))->toStartWith('text/javascript')
        ->and($response->headers->get('Service-Worker-Allowed'))->toBe('/admin')
        ->and($response->headers->get('Cache-Control'))->toContain('no-store');

    $script = $response->getContent();
    // Seule la page « Hors connexion » et une icône sont mises en cache à l'installation.
    expect($script)->toContain('const PRECACHE = ["/admin/hors-connexion","/images/pwa/icon-192.png"]')
        // Les pages viennent du réseau ; hors connexion, la page d'information, jamais une copie.
        ->and($script)->toContain('event.respondWith(fetch(request).catch(() => caches.match(OFFLINE_URL)))')
        // Seuls les préfixes statiques passent par le cache.
        ->and($script)->toContain("const STATIC_PREFIXES = ['/build/', '/fonts/', '/images/']")
        ->and(substr_count($script, 'cache.put('))->toBe(1);
});

it('sert une page « Hors connexion » autonome, sans session ni donnée', function () {
    $response = $this->get('/admin/hors-connexion')->assertOk()->assertSee('Hors connexion');

    $html = $response->getContent();
    $rules = substr($html, (int) strpos($html, 'body {'), (int) strpos($html, '</style>') - (int) strpos($html, 'body {'));

    expect($html)->toContain(':root {')
        ->and($html)->not->toMatch('/@theme\s*\{/')
        // Règles propres à la page : couleurs et rayons par les tokens seulement.
        ->and($rules)->toContain('var(--color-marine-900)')
        ->and($rules)->not->toMatch('/#[0-9A-Fa-f]{3,8}\b/')
        ->and($rules)->not->toMatch('/rgba?\(/');
});

it('ajoute les balises d\'installation aux pages du back-office, et la clé de push seulement si elle existe', function () {
    $user = withTwoFactor(userWithProfile(Role::SuperAdmin));

    config(['webpush.vapid.public_key' => null]);
    $this->actingAs($user)->get('/admin/profile')
        ->assertOk()
        ->assertSee('<link rel="manifest" href="'.route('pwa.manifest').'">', false)
        ->assertSee('apple-touch-icon.png', false)
        ->assertSee('name="aviator-sw"', false)
        ->assertDontSee('aviator-push-key', false)
        ->assertSee('Notifications sur cet appareil');

    config(['webpush.vapid.public_key' => 'BPublicKeyForTest']);
    $this->actingAs($user)->get('/admin/profile')
        ->assertSee('<meta name="aviator-push-key" content="BPublicKeyForTest">', false);

    config(['aviator.push.enabled' => false]);
    $this->actingAs($user)->get('/admin/profile')->assertDontSee('aviator-push-key', false);
});
