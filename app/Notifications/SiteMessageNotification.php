<?php

declare(strict_types=1);

namespace App\Notifications;

use App\Enums\NotificationType;
use App\Filament\Pages\CustomerFollowUpPage;
use Filament\Actions\Action;
use Filament\Notifications\Notification as FilamentNotification;

/**
 * Message d'un visiteur du site public (D128) : aux utilisateurs de l'agence choisie. Ni nom,
 * ni coordonnées, ni texte (RG-20) : « Suivi clients » montre le message à qui y a droit.
 */
final class SiteMessageNotification extends AviatorNotification
{
    public const TITLE = 'Nouveau message d\'un visiteur du site';

    public const PUSH_TITLE = 'Message d\'un visiteur du site';

    public const PUSH_BODY = 'Un visiteur a écrit à votre agence.';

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
