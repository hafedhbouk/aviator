<?php

use App\Filament\Support\InitialsAvatarProvider;
use App\Models\Agency;
use App\Support\Authorization\Role;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

/*
 * Revue de sécurité (phase 9, lot L17, D93) : aucune page ne charge de ressource d'un autre
 * site (données en Tunisie, politique de sécurité du contenu limitée à l'application).
 * Trouvé par la revue : l'avatar par défaut de Filament venait de ui-avatars.com, avec les
 * initiales de l'utilisateur ; il est désormais dessiné sur place.
 */

it('dessine l\'avatar par défaut sur place, sans service extérieur', function () {
    $user = userWithProfile(Role::SuperAdmin, ['name' => 'Salma Ben Ali']);
    $url = Filament::getPanel('admin')->getDefaultAvatarProvider() === InitialsAvatarProvider::class
        ? Filament::getUserAvatarUrl($user) : '';

    expect($url)->toStartWith('data:image/svg+xml;base64,')
        ->and(base64_decode(substr($url, strlen('data:image/svg+xml;base64,'))))->toContain('>SB</text>');
});

it('ne charge aucune ressource d\'un autre site sur les écrans principaux', function (Role $role) {
    $sfax = Agency::factory()->create(['code' => 'SFX', 'name' => 'Sfax']);
    $user = $role === Role::AgencyUser
        ? userWithProfile($role, ['agency_id' => $sfax->id])
        : withTwoFactor(userWithProfile($role));
    $this->actingAs($user);
    $host = parse_url((string) config('app.url'), PHP_URL_HOST);
    $foreign = [];

    foreach (['filament.admin.pages.dashboard', 'filament.admin.pages.comptoir.jour', 'filament.admin.auth.profile'] as $page) {
        $html = $this->get(route($page))->assertOk()->getContent();
        preg_match_all('/\b(?:src|href|action|srcset|poster)\s*=\s*["\']([^"\']+)["\']/i', (string) $html, $matches);

        foreach ($matches[1] as $value) {
            $urlHost = str_starts_with($value, '//') ? parse_url('https:'.$value, PHP_URL_HOST) : parse_url($value, PHP_URL_HOST);

            if (is_string($urlHost) && $urlHost !== $host) {
                $foreign[] = "{$page} : {$value}";
            }
        }
    }

    expect($foreign)->toBe([]);
})->with([
    'super admin' => [Role::SuperAdmin],
    'agent' => [Role::AgencyUser],
]);
