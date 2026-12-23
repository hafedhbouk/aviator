<?php

declare(strict_types=1);

namespace App\Notifications;

use App\Enums\NotificationType;
use App\Filament\Resources\Fines\FineResource;
use App\Models\Fine;
use App\Support\Ui\Format;
use Filament\Actions\Action;
use Filament\Notifications\Notification as FilamentNotification;

/**
 * Échéance de paiement d'une amende (avenant « Évolutions du parc », lot E6, Q140). Le push
 * ne dit rien d'autre ; numéro, véhicule, montant et date ne figurent que dans le centre de
 * notifications.
 */
final class FineDueNotification extends AviatorNotification
{
    public const PUSH_TITLE = 'Amende à régler';

    public const PUSH_BODY = 'Une amende arrive à échéance : ouvrez l\'application pour la voir.';

    public function __construct(
        public readonly int $fineId,
        public readonly string $number,
        public readonly string $vehicle,
        public readonly string $amount,
        public readonly string $dueOn,
    ) {}

    public static function for(Fine $fine): self
    {
        return new self($fine->id, $fine->number, $fine->vehicle->label(), Format::money($fine->amount), Format::date($fine->due_on));
    }

    public function type(): NotificationType
    {
        return NotificationType::FineDue;
    }

    public function url(): string
    {
        return FineResource::getUrl('view', ['record' => $this->fineId], panel: 'admin');
    }

    protected function inApp(): FilamentNotification
    {
        return FilamentNotification::make()
            ->title('Amende '.$this->number.' à régler avant le '.$this->dueOn)
            ->body('Véhicule '.$this->vehicle.', '.$this->amount.'. Décidez de la suite (désignation, prise en charge, contestation) avant l\'échéance.')
            ->warning()
            ->actions([Action::make('open')->label('Ouvrir')->url($this->url())]);
    }
}
