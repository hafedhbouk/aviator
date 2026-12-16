<?php

declare(strict_types=1);

namespace App\Notifications\Client;

use App\Domain\CustomerPortal\Notifications\CustomerPushPreferences;
use App\Enums\CustomerNotificationType;
use App\Models\CustomerAccount;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueueAfterCommit;
use Illuminate\Notifications\Notification;
use InvalidArgumentException;
use NotificationChannels\WebPush\WebPushChannel;
use NotificationChannels\WebPush\WebPushMessage;

/**
 * Notification au client de l'espace en ligne (L-20, D120) : une classe par famille
 * d'événements, deux canaux.
 *  - `database` : toujours ; centre de notifications de l'espace client (« Tout reste
 *    consultable dans votre espace »).
 *  - `webpush` : aux appareils du compte, selon CustomerPushPreferences (cinq événements
 *    réglables ; les réponses de l'agence aux demandes du client suivent toujours).
 * Textes **génériques définis dans la classe** (TEXTS) : ni montant, ni nom, ni date, ni motif
 * (RG-20), contrôlé par tests/Arch/PushTextTest.php. Lien relatif vers la page de l'espace
 * client, ouverte après connexion. Envoyée par la file `database`, après validation de la
 * transaction qui l'a déclenchée.
 * Compte fermé : aucun push (CustomerPushPreferences) ; données effacées : plus aucun avis.
 */
abstract class ClientNotification extends Notification implements ShouldQueueAfterCommit
{
    use Queueable;

    /** @var array<string, array{0: string, 1: string}> événement => [titre, texte] */
    public const TEXTS = [];

    /** Durée de vie du push chez le service : au-delà, il n'est plus remis. */
    public const PUSH_TTL_SECONDS = 86400;

    /** Pas `readonly` : la file restaure les propriétés depuis la classe fille (SerializesModels). */
    public string $event;

    public function __construct(string $event)
    {
        $this->event = $event;

        if (! array_key_exists($event, static::TEXTS)) {
            throw new InvalidArgumentException('Événement inconnu pour '.static::class." : {$event}.");
        }
    }

    /** Événement réglable par le client (L-20) ; null : réponse à sa demande, toujours envoyée. */
    public function preference(): ?CustomerNotificationType
    {
        return null;
    }

    /** Page de l'espace client concernée, ouverte au toucher du push. */
    abstract public function url(): string;

    /**
     * Données propres à la notification, ajoutées au centre (numéro du document, jamais un montant).
     *
     * @return array<string, string>
     */
    protected function extra(): array
    {
        return [];
    }

    /**
     * @return list<string>
     */
    public function via(object $notifiable): array
    {
        // Données effacées (L-05) : aucune trace nouvelle dans le compte, ni push ni centre.
        if ($notifiable instanceof CustomerAccount && $notifiable->data_erased_at !== null) {
            return [];
        }

        return $notifiable instanceof CustomerAccount && app(CustomerPushPreferences::class)->allows($notifiable, $this->preference())
            ? ['database', WebPushChannel::class]
            : ['database'];
    }

    /**
     * @return array<string, string>
     */
    public function toDatabase(object $notifiable): array
    {
        [$title, $body] = static::TEXTS[$this->event];

        return ['event' => $this->event, 'title' => $title, 'body' => $body, 'url' => self::relative($this->url()), ...$this->extra()];
    }

    public function toWebPush(object $notifiable, Notification $notification): WebPushMessage
    {
        [$title, $body] = static::TEXTS[$this->event];

        return (new WebPushMessage)
            ->title($title)
            ->body($body)
            ->icon('/images/pwa/icon-192.png')
            ->tag('aviator-client-'.$this->event)
            ->data(['url' => self::relative($this->url())])
            ->options(['TTL' => self::PUSH_TTL_SECONDS]);
    }

    /** Chemin seul : le service de push ne voit jamais l'adresse complète du serveur. */
    public static function relative(string $url): string
    {
        $path = (string) parse_url($url, PHP_URL_PATH);
        $query = parse_url($url, PHP_URL_QUERY);

        return ($path !== '' ? $path : '/').(is_string($query) && $query !== '' ? '?'.$query : '');
    }
}
