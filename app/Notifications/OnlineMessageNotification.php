<?php

declare(strict_types=1);

namespace App\Notifications;

use App\Enums\NotificationType;
use App\Filament\Pages\CustomerFollowUpPage;
use Filament\Actions\Action;
use Filament\Notifications\Notification as FilamentNotification;

/**
 * Message ou réclamation écrit dans l'espace client (L-18) : aux utilisateurs de l'agence du
 * fil. Ni nom, ni objet, ni texte (RG-20) : « Suivi clients » montre le fil à qui y a droit.
 */
final class OnlineMessageNotification extends AviatorNotification
{
    public const TITLE = 'Nouveau message d\'un client en ligne';

    public const PUSH_TITLE = 'Message d\'un client en ligne';

    public const PUSH_BODY = 'Un client a écrit depuis son espace en ligne.';

    public function type(): NotificationType
    {
        return NotificationType::CustomerRequest;
    }

    public function url(): string
    {
        return CustomerFollowUpPage::getUrl();
    }

    protected function inApp(): FilamentNotification
    {
        return FilamentNotification::make()
            ->title(self::TITLE)
            ->body('À lire et à traiter dans « Suivi clients ».')
            ->info()
            ->actions([Action::make('open')->label('Voir les messages')->url($this->url())]);
    }
}
