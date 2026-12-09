<?php

declare(strict_types=1);

namespace App\Notifications;

use App\Enums\NotificationType;
use Filament\Actions\Action;
use Filament\Notifications\Notification as FilamentNotification;

/**
 * Décision du super admin sur une demande, à son auteur. Urgente (D20).
 */
final class ApprovalDecidedNotification extends AviatorNotification
{
    public const PUSH_TITLE = 'Demande d\'approbation traitée';

    public const PUSH_BODY = 'Le super admin a répondu à votre demande.';

    /**
     * @param  string|null  $warning  avertissement de l'effet de la décision (lu dans l'application)
     * @param  string|null  $documentUrl  document concerné (réservation, contrat, fiche)
     */
    public function __construct(
        public readonly bool $approved,
        public readonly ?string $warning,
        public readonly ?string $documentUrl,
        public readonly string $documentLabel = 'Ouvrir',
    ) {}

    public function type(): NotificationType
    {
        return NotificationType::ApprovalDecision;
    }

    public function url(): string
    {
        return $this->documentUrl ?? '/admin';
    }

    protected function inApp(): FilamentNotification
    {
        $notification = FilamentNotification::make()
            ->title($this->approved ? 'Votre demande d\'approbation est approuvée' : 'Votre demande d\'approbation est refusée')
            ->body($this->warning)
            ->icon('heroicon-o-check-badge');

        $this->approved ? $notification->success() : $notification->danger();

        if ($this->documentUrl !== null) {
            $notification->actions([Action::make('open')->label($this->documentLabel)->url($this->documentUrl)]);
        }

        return $notification;
    }
}
