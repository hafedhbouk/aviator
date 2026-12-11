<?php

declare(strict_types=1);

namespace App\Notifications;

use App\Enums\NotificationType;
use App\Filament\Resources\Contracts\ContractResource;
use Filament\Actions\Action;
use Filament\Notifications\Notification as FilamentNotification;

/**
 * Retour en retard d'un contrat (A-09, C-05), aux utilisateurs de son agence.
 */
final class LateReturnNotification extends AviatorNotification
{
    public const TITLE = 'Retour en retard';

    public const BODY = 'Un véhicule n\'est pas revenu à l\'heure prévue.';

    public const PUSH_TITLE = self::TITLE;

    public const PUSH_BODY = self::BODY;

    public function __construct(public readonly int $contractId) {}

    public function type(): NotificationType
    {
        return NotificationType::LateReturn;
    }

    public function url(): string
    {
        return ContractResource::getUrl('view', ['record' => $this->contractId]);
    }

    protected function inApp(): FilamentNotification
    {
        return FilamentNotification::make()
            ->title(self::TITLE)
            ->body(self::BODY)
            ->danger()
            ->actions([Action::make('open')->label('Ouvrir le contrat')->url($this->url())]);
    }
}
