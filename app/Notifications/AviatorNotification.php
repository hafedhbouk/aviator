<?php

declare(strict_types=1);

namespace App\Notifications;

use App\Domain\Notifications\PushPreferences;
use App\Enums\NotificationType;
use App\Models\User;
use Filament\Notifications\Notification as FilamentNotification;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueueAfterCommit;
use Illuminate\Notifications\Notification;
use NotificationChannels\WebPush\WebPushChannel;
use NotificationChannels\WebPush\WebPushMessage;

/**
 * Notification d'Aviator (D86) : une classe par événement, deux canaux.
 *  - `database` : toujours, le centre de notifications reçoit tout (D87) ; contenu de la
 *    notification Filament, lu après connexion.
 *  - `webpush` : selon PushPreferences ; texte **générique défini dans la classe**
 *    (PUSH_TITLE, PUSH_BODY) : aucun montant, nom, motif ni immatriculation (J-14, RG-20),
 *    contrôlé par tests/Arch/PushTextTest.php ; lien relatif vers la page concernée.
 * Envoyée par la file `database` (traitée par le planificateur), après validation de la
 * transaction qui l'a déclenchée ; un compte désactivé ne reçoit rien.
 */
abstract class AviatorNotification extends Notification implements ShouldQueueAfterCommit
{
    use Queueable;

    public const PUSH_TITLE = '';

    public const PUSH_BODY = '';

    /** Durée de vie du push chez le service : au-delà, il n'est plus remis. */
    public const PUSH_TTL_SECONDS = 86400;

    abstract public function type(): NotificationType;

    /** Notification du centre (titre, texte, ton, bouton « Ouvrir »). */
    abstract protected function inApp(): FilamentNotification;

    /** Page concernée, ouverte au clic sur le push (adresse de l'application). */
    abstract public function url(): string;

    /**
     * @return list<string>
     */
    public function via(User $notifiable): array
    {
        if (! $notifiable->is_active) {
            return [];
        }

        return app(PushPreferences::class)->allows($notifiable, $this->type())
            ? ['database', WebPushChannel::class]
            : ['database'];
    }

    /**
     * @return array<string, mixed>
     */
    public function toDatabase(User $notifiable): array
    {
        return $this->inApp()->getDatabaseMessage();
    }

    public function toWebPush(User $notifiable, Notification $notification): WebPushMessage
    {
        return (new WebPushMessage)
            ->title(static::PUSH_TITLE)
            ->body($this->pushBody())
            ->icon('/images/pwa/icon-192.png')
            ->tag('aviator-'.$this->type()->value)
            ->data(['url' => self::relative($this->url())])
            ->options(['TTL' => self::PUSH_TTL_SECONDS]);
    }

    /** Texte du push : PUSH_BODY, sauf une classe qui n'y ajoute qu'un nombre (D88). */
    public function pushBody(): string
    {
        return static::PUSH_BODY;
    }

    /** Chemin seul : le service de push ne voit jamais l'adresse complète du serveur. */
    private static function relative(string $url): string
    {
        $path = (string) parse_url($url, PHP_URL_PATH);
        $query = parse_url($url, PHP_URL_QUERY);

        return ($path !== '' ? $path : '/admin').(is_string($query) && $query !== '' ? '?'.$query : '');
    }
}
