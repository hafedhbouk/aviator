<?php

declare(strict_types=1);

namespace App\Http\Controllers\Client;

use App\Domain\CustomerPortal\CustomerPortal;
use App\Domain\CustomerPortal\Notifications\MyNotifications;
use App\Domain\Notifications\PushEndpoints;
use App\Support\Ui\DesignTokens;
use Illuminate\Contracts\View\View;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Validation\Rule;

/**
 * Notifications de l'espace client (L-20, D120) : centre de notifications, préférences des
 * cinq événements, abonnement de cet appareil (push), service worker. Un compte ne gère que
 * ses propres appareils ; l'adresse du service de push est contrôlée (PushEndpoints).
 * Règles : MyNotifications.
 */
class NotificationsController
{
    public function index(CustomerPortal $portal, MyNotifications $notifications): View
    {
        abort_if($portal->account() === null, 404);

        // Liste lue avant de marquer lu : la page signale encore les nouvelles.
        $items = $notifications->latest();
        $notifications->markAllRead();

        return view('client.pages.notifications', ['items' => $items]);
    }

    public function preference(Request $request, CustomerPortal $portal, MyNotifications $notifications): RedirectResponse
    {
        $account = $portal->account();
        abort_if($account === null, 404);

        $notifications->setPreference($account, (string) $request->input('type'), $request->boolean('active'));

        return redirect()->to(route('client.account').'#preferences')->with('status', 'Préférence de notification enregistrée.');
    }

    public function subscribe(Request $request, CustomerPortal $portal, MyNotifications $notifications): JsonResponse
    {
        $account = $portal->account();
        abort_if($account === null, 404);

        $data = $request->validate([
            'endpoint' => ['required', 'string', 'max:1024', 'url:https'],
            'keys.p256dh' => ['required', 'string', 'max:255', 'regex:/^[A-Za-z0-9_\-=+\/]+$/'],
            'keys.auth' => ['required', 'string', 'max:255', 'regex:/^[A-Za-z0-9_\-=+\/]+$/'],
            'contentEncoding' => ['nullable', 'string', Rule::in(['aesgcm', 'aes128gcm'])],
        ]);

        if (! PushEndpoints::isAllowed((string) $data['endpoint'])) {
            return response()->json(['message' => 'Service de notification non reconnu.'], 422);
        }

        $notifications->subscribe(
            $account,
            (string) $data['endpoint'],
            (string) data_get($data, 'keys.p256dh'),
            (string) data_get($data, 'keys.auth'),
            (string) ($data['contentEncoding'] ?? 'aes128gcm'),
            (string) $request->userAgent(),
        );

        return response()->json(['message' => 'Notifications activées sur ce téléphone.'], 201);
    }

    public function unsubscribe(Request $request, CustomerPortal $portal, MyNotifications $notifications): JsonResponse
    {
        $account = $portal->account();
        abort_if($account === null, 404);

        $data = $request->validate(['endpoint' => ['required', 'string', 'max:1024']]);
        $notifications->unsubscribe($account, (string) $data['endpoint']);

        return response()->json(['message' => 'Notifications désactivées sur ce téléphone.']);
    }

    /**
     * Manifeste de l'espace client : sur iPhone, le push n'est possible qu'une fois l'espace
     * ajouté à l'écran d'accueil. Aucun contenu, aucune donnée.
     */
    public function manifest(): JsonResponse
    {
        $theme = DesignTokens::color('marine-900');
        $home = route('client.home', absolute: false);

        return response()->json([
            'id' => $home,
            'name' => 'Aviator Rent Car',
            'short_name' => 'Aviator',
            'lang' => 'fr',
            'start_url' => $home,
            'scope' => $home,
            'display' => 'standalone',
            'background_color' => $theme,
            'theme_color' => $theme,
            'icons' => [
                ['src' => asset('images/pwa/icon-192.png'), 'sizes' => '192x192', 'type' => 'image/png', 'purpose' => 'any'],
                ['src' => asset('images/pwa/icon-512.png'), 'sizes' => '512x512', 'type' => 'image/png', 'purpose' => 'any'],
            ],
        ], 200, ['Content-Type' => 'application/manifest+json'], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
    }

    public function serviceWorker(): Response
    {
        return response()
            ->view('pwa.client-service-worker')
            ->header('Content-Type', 'text/javascript; charset=utf-8')
            ->header('Cache-Control', 'no-cache, no-store, must-revalidate');
    }
}
