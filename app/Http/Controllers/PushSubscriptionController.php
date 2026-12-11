<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Domain\Notifications\PushEndpoints;
use App\Models\PushSubscription;
use App\Models\User;
use App\Notifications\TestPushNotification;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Minishlink\WebPush\MessageSentReport;
use NotificationChannels\WebPush\WebPushChannel;

/**
 * Abonnement de l'appareil de l'utilisateur connecté aux notifications push (J-12, J-13,
 * D86, D87). Un utilisateur ne gère que ses propres abonnements ; l'adresse du service
 * de push est contrôlée (PushEndpoints).
 */
final class PushSubscriptionController
{
    public function store(Request $request): JsonResponse
    {
        $user = self::user($request);

        $data = $request->validate([
            'endpoint' => ['required', 'string', 'max:1024', 'url:https'],
            'keys.p256dh' => ['required', 'string', 'max:255', 'regex:/^[A-Za-z0-9_\-=+\/]+$/'],
            'keys.auth' => ['required', 'string', 'max:255', 'regex:/^[A-Za-z0-9_\-=+\/]+$/'],
            'contentEncoding' => ['nullable', 'string', Rule::in(['aesgcm', 'aes128gcm'])],
        ]);

        $endpoint = (string) $data['endpoint'];

        if (! PushEndpoints::isAllowed($endpoint)) {
            activity('security')->causedBy($user)->event('push_endpoint_refused')
                ->withProperties(['host' => parse_url($endpoint, PHP_URL_HOST)])
                ->log('Abonnement push refusé : service de push inconnu');

            return response()->json(['message' => 'Service de notification non reconnu.'], 422);
        }

        /** @var PushSubscription $subscription */
        $subscription = $user->updatePushSubscription(
            $endpoint,
            (string) data_get($data, 'keys.p256dh'),
            (string) data_get($data, 'keys.auth'),
            (string) ($data['contentEncoding'] ?? 'aes128gcm'),
        );
        $subscription->forceFill(['user_agent' => Str::limit((string) $request->userAgent(), 250, '')])->save();

        return response()->json(['message' => 'Notifications activées sur cet appareil.'], 201);
    }

    public function destroy(Request $request): JsonResponse
    {
        $data = $request->validate(['endpoint' => ['required', 'string', 'max:1024']]);

        // deletePushSubscription ne supprime que les abonnements de cet utilisateur.
        self::user($request)->deletePushSubscription((string) $data['endpoint']);

        return response()->json(['message' => 'Notifications désactivées sur cet appareil.']);
    }

    /**
     * Notification d'essai vers les appareils de l'utilisateur ; nombre d'envois réussis.
     */
    public function test(Request $request): JsonResponse
    {
        $user = self::user($request);

        if (! config('aviator.push.enabled')) {
            return response()->json(['message' => 'Les notifications push sont désactivées.'], 422);
        }

        if ($user->pushSubscriptions()->doesntExist()) {
            return response()->json(['message' => 'Aucun appareil abonné : activez d\'abord les notifications.'], 422);
        }

        /** @var list<MessageSentReport> $reports */
        $reports = app(WebPushChannel::class)->send($user, new TestPushNotification);
        $sent = count(array_filter($reports, fn (MessageSentReport $report): bool => $report->isSuccess()));

        if ($sent > 0) {
            $user->pushSubscriptions()
                ->whereIn('endpoint', array_map(fn (MessageSentReport $report): string => $report->getEndpoint(), array_filter($reports, fn (MessageSentReport $report): bool => $report->isSuccess())))
                ->update(['last_used_at' => CarbonImmutable::now()]);
        }

        return response()->json([
            'message' => $sent > 0
                ? "Notification d'essai envoyée à {$sent} appareil(s)."
                : 'Échec de l\'envoi : réactivez les notifications sur cet appareil.',
            'sent' => $sent,
        ], $sent > 0 ? 200 : 502);
    }

    private static function user(Request $request): User
    {
        $user = $request->user();
        abort_unless($user instanceof User && $user->is_active, 403);

        return $user;
    }
}
