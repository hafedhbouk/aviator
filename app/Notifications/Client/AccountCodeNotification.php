<?php

declare(strict_types=1);

namespace App\Notifications\Client;

use App\Enums\CustomerCodePurpose;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * Courriel de sécurité du compte client (L-01) : code à 6 chiffres de vérification de
 * l'adresse ou de réinitialisation du mot de passe. Seul usage de l'e-mail pour les clients
 * (sécurité des comptes) ; aucune autre donnée que le code. Envoi immédiat, hors file :
 * le client attend le code à l'écran.
 */
final class AccountCodeNotification extends Notification
{
    public function __construct(
        public readonly CustomerCodePurpose $purpose,
        public readonly string $code,
    ) {}

    /**
     * @return list<string>
     */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $minutes = (int) config('aviator.client.code_ttl_minutes');

        return (new MailMessage)
            ->subject($this->purpose->subject())
            ->greeting('Bonjour,')
            ->line(match ($this->purpose) {
                CustomerCodePurpose::EmailVerification => 'Voici le code qui confirme votre adresse e-mail dans l\'espace client Aviator :',
                CustomerCodePurpose::PasswordReset => 'Voici le code qui permet de choisir un nouveau mot de passe pour votre espace client Aviator :',
            })
            ->line('**'.$this->code.'**')
            ->line("Ce code est valable {$minutes} minutes et ne sert qu'une fois.")
            ->line('Si vous n\'êtes pas à l\'origine de cette demande, ignorez ce message : votre compte reste inchangé.')
            ->salutation('Aviator Rent Car');
    }
}
