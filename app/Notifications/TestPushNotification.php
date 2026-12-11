<?php

declare(strict_types=1);

namespace App\Notifications;

use App\Models\User;
use Illuminate\Notifications\Notification;
use NotificationChannels\WebPush\WebPushChannel;
use NotificationChannels\WebPush\WebPushMessage;

/**
 * Notification d'essai envoyée à la demande de l'utilisateur (J-13, D87) vers ses seuls
 * appareils ; texte générique (J-14). Envoyée immédiatement, sans file, pour que
 * l'utilisateur voie le résultat.
 */
final class TestPushNotification extends Notification
{
    public const TITLE = 'Notification d\'essai';

    public const BODY = 'Les notifications fonctionnent sur cet appareil.';

    /**
     * @return list<string>
     */
    public function via(User $notifiable): array
    {
        return [WebPushChannel::class];
    }

    public function toWebPush(User $notifiable, Notification $notification): WebPushMessage
    {
        return (new WebPushMessage)
            ->title(self::TITLE)
            ->body(self::BODY)
            ->icon('/images/pwa/icon-192.png')
            ->tag('aviator-test')
            ->data(['url' => '/admin'])
            ->options(['TTL' => 300]);
    }
}
