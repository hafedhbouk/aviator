<?php

declare(strict_types=1);

namespace App\Notifications;

use App\Enums\NotificationType;
use App\Filament\Resources\Contracts\ContractResource;
use Filament\Actions\Action;
use Filament\Notifications\Notification as FilamentNotification;

/**
 * Demande de prolongation envoyée depuis l'espace client (L-15, D116) : aux utilisateurs
 * de l'agence du contrat. Ni nom, ni dates, ni montant (RG-20) : le contrat ouvert montre
 * la demande à qui y a droit.
 */
final class CustomerRequestNotification extends AviatorNotification
{
    public const TITLE = 'Nouvelle demande de prolongation en ligne';

    public const PUSH_TITLE = 'Demande de prolongation en ligne';

    public const PUSH_BODY = 'Une demande de prolongation attend votre réponse.';

    public function __construct(public readonly int $contractId) {}

    public function type(): NotificationType
    {
        return NotificationType::CustomerRequest;
    }

    public function url(): string
    {
        return ContractResource::getUrl('view', ['record' => $this->contractId]);
    }

    protected function inApp(): FilamentNotification
    {
        return FilamentNotification::make()
            ->title(self::TITLE)
            ->body('À accepter ou refuser depuis le contrat.')
            ->info()
            ->actions([Action::make('open')->label('Ouvrir le contrat')->url($this->url())]);
    }
}
