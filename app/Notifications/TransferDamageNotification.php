<?php

declare(strict_types=1);

namespace App\Notifications;

use App\Enums\NotificationType;
use App\Filament\Resources\Transfers\TransferResource;
use App\Models\Transfer;
use Filament\Actions\Action;
use Filament\Notifications\Notification as FilamentNotification;

/**
 * Nouveau dommage constaté à l'arrivée d'un transfert (complément « Évolutions du parc », C5d,
 * TODO(Q154)), signalé au siège à la réception. Le push ne dit rien d'autre ; numéro, véhicule
 * et nombre de dommages ne figurent que dans le centre de notifications.
 */
final class TransferDamageNotification extends AviatorNotification
{
    public const PUSH_TITLE = 'Dommage à l\'arrivée d\'un transfert';

    public const PUSH_BODY = 'Un dommage a été constaté à l\'arrivée d\'un transfert : ouvrez l\'application pour le voir.';

    public function __construct(
        public readonly int $transferId,
        public readonly string $number,
        public readonly string $vehicle,
        public readonly int $count,
    ) {}

    public static function for(Transfer $transfer, int $count): self
    {
        return new self($transfer->id, $transfer->number, $transfer->vehicle->label(), $count);
    }

    public function type(): NotificationType
    {
        return NotificationType::TransferDamage;
    }

    public function url(): string
    {
        return TransferResource::getUrl('view', ['record' => $this->transferId], panel: 'admin');
    }

    protected function inApp(): FilamentNotification
    {
        $damages = $this->count === 1 ? '1 nouveau dommage' : $this->count.' nouveaux dommages';

        return FilamentNotification::make()
            ->title('Transfert '.$this->number.' : '.$damages.' à l\'arrivée')
            ->body('Véhicule '.$this->vehicle.'. Vérifiez les dommages sur la fiche du transfert ; un sinistre peut être déclaré depuis celle-ci.')
            ->warning()
            ->actions([Action::make('open')->label('Ouvrir')->url($this->url())]);
    }
}
