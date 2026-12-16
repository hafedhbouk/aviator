<?php

declare(strict_types=1);

namespace App\Notifications\Client;

use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * Courriel de sécurité (L-01, D112) : une inscription a été tentée avec une adresse déjà
 * inscrite. L'écran ne le dit pas (il affiche la même suite qu'une inscription nouvelle) :
 * seul le titulaire de l'adresse l'apprend.
 */
final class ExistingAccountNotification extends Notification
{
    /**
     * @return list<string>
     */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        return (new MailMessage)
            ->subject('Vous avez déjà un compte Aviator')
            ->greeting('Bonjour,')
            ->line('Une demande de création de compte vient d\'être faite avec votre adresse e-mail. Vous avez déjà un compte dans l\'espace client Aviator.')
            ->line('Connectez-vous avec votre mot de passe habituel ; si vous l\'avez oublié, utilisez « Mot de passe oublié » sur la page de connexion.')
            ->line('Si vous n\'êtes pas à l\'origine de cette demande, ignorez ce message : votre compte reste inchangé.')
            ->salutation('Aviator Rent Car');
    }
}
