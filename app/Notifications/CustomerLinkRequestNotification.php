<?php

declare(strict_types=1);

namespace App\Notifications;

use App\Enums\NotificationType;
use App\Filament\Pages\CustomerLinkRequestsPage;
use Filament\Actions\Action;
use Filament\Notifications\Notification as FilamentNotification;

/**
 * Demande de rattachement d'un compte en ligne à une fiche (L-02, D112) : aux utilisateurs
 * de l'agence de la fiche. Ni nom, ni numéro (RG-20) : la page des rattachements montre la
 * demande à qui y a droit.
 */
final class CustomerLinkRequestNotification extends AviatorNotification
{
    public const TITLE = 'Nouvelle demande de rattachement en ligne';

    public const PUSH_TITLE = 'Demande de rattachement en ligne';

    public const PUSH_BODY = 'Un client demande à retrouver ses locations dans son espace en ligne.';

    public function type(): NotificationType
    {
        return NotificationType::CustomerRequest;
    }

    public function url(): string
    {
        return CustomerLinkRequestsPage::getUrl();
    }

    protected function inApp(): FilamentNotification
    {
        return FilamentNotification::make()
            ->title(self::TITLE)
            ->body('À vérifier, puis à valider ou refuser.')
            ->info()
            ->actions([Action::make('open')->label('Voir les rattachements')->url($this->url())]);
    }
}
