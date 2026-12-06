<?php

declare(strict_types=1);

namespace App\Domain\Maintenance\Actions;

use App\Domain\Maintenance\Exceptions\MaintenanceException;
use App\Domain\Maintenance\MaintenanceVehicleState;
use App\Enums\MaintenanceOrderStatus;
use App\Models\MaintenanceOrder;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * Annule une intervention non close (D69) : motif obligatoire, occupation libérée, véhicule
 * rendu « Disponible » s'il était en maintenance pour elle. Aucune dépense. Jamais de
 * suppression (document numéroté). Admin et super admin seulement (D70).
 */
final class CancelMaintenanceOrder
{
    public const MIN_REASON_LENGTH = 5;

    public function __construct(private readonly MaintenanceVehicleState $state) {}

    public function handle(MaintenanceOrder $order, string $reason, User $actor): MaintenanceOrder
    {
        $reason = trim($reason);

        if (mb_strlen($reason) < self::MIN_REASON_LENGTH) {
            throw MaintenanceException::reasonRequired(self::MIN_REASON_LENGTH);
        }

        return DB::transaction(function () use ($order, $reason, $actor): MaintenanceOrder {
            $locked = MaintenanceOrder::query()->withoutGlobalScopes()->lockForUpdate()->findOrFail($order->id);

            if (! $actor->can('cancel', $locked)) {
                throw in_array($locked->status, [MaintenanceOrderStatus::Done, MaintenanceOrderStatus::Cancelled], true)
                    ? MaintenanceException::invalidStatus($locked->status->label(), 'annulation')
                    : MaintenanceException::notAllowed('annulation de l\'intervention');
            }

            $locked->fill([
                'status' => MaintenanceOrderStatus::Cancelled,
                'cancellation_reason' => $reason,
                'cancelled_at' => CarbonImmutable::now(),
                'cancelled_by' => $actor->id,
            ])->save();

            $this->state->leave($locked, $actor, "Intervention {$locked->number} annulée : {$reason}");
            $order->setRawAttributes($locked->getAttributes(), true);

            return $locked;
        });
    }
}
