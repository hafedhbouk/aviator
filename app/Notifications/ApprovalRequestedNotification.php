<?php

declare(strict_types=1);

namespace App\Notifications;

use App\Enums\NotificationType;
use App\Filament\Resources\ApprovalRequests\ApprovalRequestResource;
use Filament\Actions\Action;
use Filament\Notifications\Notification as FilamentNotification;

/**
 * Nouvelle demande d'approbation, aux utilisateurs qui les décident (J-09, scénario 19).
 * Urgente : envoyée par UrgentNotificationDispatcher (D20).
 */
final class ApprovalRequestedNotification extends AviatorNotification
{
    public const TITLE = 'Nouvelle demande d\'approbation à traiter';

    public const PUSH_TITLE = 'Demande d\'approbation';

    public const PUSH_BODY = 'Une nouvelle demande attend votre décision.';

    public function __construct(public readonly int $approvalRequestId) {}

    public function type(): NotificationType
    {
        return NotificationType::ApprovalRequest;
    }

    public function url(): string
    {
        return ApprovalRequestResource::getUrl('view', ['record' => $this->approvalRequestId]);
    }

    protected function inApp(): FilamentNotification
    {
        return FilamentNotification::make()
            ->title(self::TITLE)
            ->icon('heroicon-o-check-badge')
            ->warning()
            ->actions([Action::make('open')->label('Ouvrir')->url($this->url())]);
    }
}
