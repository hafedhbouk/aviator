<?php

declare(strict_types=1);

namespace App\Domain\CustomerPortal\Notifications;

use App\Domain\CustomerPortal\CustomerPortal;
use App\Enums\CustomerNotificationType;
use App\Models\CustomerAccount;
use App\Models\PushSubscription;
use Carbon\CarbonImmutable;
use Illuminate\Notifications\DatabaseNotification;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Notifications de l'espace client (L-20, D120, lot L15 de la phase 11) : centre de
 * notifications du compte connecté (« Tout reste consultable dans votre espace »), choix des
 * cinq événements réglables, appareils abonnés au push.
 *
 * - Un appareil n'appartient qu'à un destinataire : s'abonner depuis un téléphone déjà abonné
 *   par un autre compte (ou un utilisateur du back-office) le lui retire (paquet webpush).
 * - Notifications du seul compte connecté ; les plus anciennes au-delà de LIMIT restent en
 *   base, non affichées.
 */
final class MyNotifications
{
    public const LIMIT = 50;

    public function __construct(
        private readonly CustomerPortal $portal,
        private readonly CustomerPushPreferences $preferences,
    ) {}

    /**
     * @return list<NotificationItem>
     */
    public function latest(): array
    {
        $account = $this->portal->account();

        if ($account === null) {
            return [];
        }

        return $account->notifications()->limit(self::LIMIT)->get()
            ->map(fn (DatabaseNotification $notification): NotificationItem => new NotificationItem(
                title: (string) ($notification->data['title'] ?? 'Notification'),
                body: (string) ($notification->data['body'] ?? ''),
                at: CarbonImmutable::instance($notification->created_at ?? CarbonImmutable::now()),
                url: self::localUrl($notification->data['url'] ?? null),
                unread: $notification->read_at === null,
            ))->values()->all();
    }

    public function unreadCount(): int
    {
        return $this->portal->account()?->unreadNotifications()->count() ?? 0;
    }

    public function markAllRead(): void
    {
        $this->portal->account()?->unreadNotifications()->update(['read_at' => CarbonImmutable::now()]);
    }

    /**
     * État des cinq interrupteurs de C-Compte.
     *
     * @return array<string, array{label: string, enabled: bool}>
     */
    public function preferences(CustomerAccount $account): array
    {
        $rows = [];

        foreach ($this->preferences->all($account) as $value => $enabled) {
            $rows[$value] = ['label' => CustomerNotificationType::from($value)->label(), 'enabled' => $enabled];
        }

        return $rows;
    }

    /**
     * @throws ValidationException type inconnu
     */
    public function setPreference(CustomerAccount $account, string $type, bool $enabled): void
    {
        $value = CustomerNotificationType::tryFrom($type);

        if ($value === null) {
            throw ValidationException::withMessages(['type' => 'Notification inconnue.']);
        }

        $this->preferences->set($account, $value, $enabled);
    }

    /** Nombre d'appareils abonnés du compte (« Notifications activées sur 1 téléphone »). */
    public function devices(CustomerAccount $account): int
    {
        return $account->pushSubscriptions()->count();
    }

    public function subscribe(CustomerAccount $account, string $endpoint, string $key, string $token, string $encoding, string $userAgent): void
    {
        /** @var PushSubscription $subscription */
        $subscription = $account->updatePushSubscription($endpoint, $key, $token, $encoding);
        $subscription->forceFill(['user_agent' => Str::limit($userAgent, 250, '')])->save();
    }

    /** Retire cet appareil, s'il appartient au compte (sinon rien). */
    public function unsubscribe(CustomerAccount $account, string $endpoint): void
    {
        $account->deletePushSubscription($endpoint);
    }

    /** Lien de la notification, seulement un chemin de l'application (jamais une autre adresse). */
    private static function localUrl(mixed $url): ?string
    {
        return is_string($url) && str_starts_with($url, '/') && ! str_starts_with($url, '//') ? $url : null;
    }
}
