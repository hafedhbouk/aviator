<?php

declare(strict_types=1);

namespace App\Http;

use App\Http\Client\ClientNavigation;
use App\Settings\OnlineSettings;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;

/**
 * Lien de retour des pages d'erreur. Une page d'erreur du site public ne mène jamais au
 * back-office (HideBackOfficeOnClientDomain), et une surface fermée n'a pas de lien.
 */
final class ErrorPageLink
{
    /**
     * @return array{url: string, label: string}|null
     */
    public static function for(Request $request): ?array
    {
        if (! self::isClientSurface($request)) {
            return ['url' => url('/admin'), 'label' => 'Retour au tableau de bord'];
        }

        $open = ClientNavigation::areaIsOpen() || app(OnlineSettings::class)->site_enabled;

        return $open && Route::has('client.home') ? ['url' => route('client.home'), 'label' => 'Retour à l\'accueil'] : null;
    }

    public static function isClientSurface(Request $request): bool
    {
        $domain = config('aviator.client.domain');

        if (is_string($domain) && $domain !== '') {
            return strcasecmp($request->getHost(), $domain) === 0;
        }

        $path = trim((string) config('aviator.client.path'), '/');

        return $request->is($path, $path.'/*');
    }
}
