<?php

declare(strict_types=1);

namespace App\Filament\Resources\MaintenanceOrders;

use App\Domain\Availability\Exceptions\ReservationException;
use App\Domain\Availability\Exceptions\VehicleUnavailable;
use App\Domain\Expenses\Exceptions\ExpenseException;
use App\Domain\Fines\Exceptions\FineException;
use App\Domain\Fleet\Exceptions\FleetException;
use App\Domain\Fleet\Exceptions\IllegalVehicleTransition;
use App\Domain\Fleet\Exceptions\VehicleNotRentable;
use App\Domain\Maintenance\Exceptions\MaintenanceException;
use App\Domain\Transfers\Exceptions\TransferException;
use Closure;
use Filament\Notifications\Notification;
use Filament\Support\Exceptions\Halt;
use Throwable;

/**
 * Écrans de la maintenance : refus métier affichés en notification, la saisie restant à
 * l'écran. Aucune règle ici : tout est décidé par App\Domain\Maintenance.
 */
final class MaintenanceScreens
{
    private const BUSINESS_REFUSALS = [
        MaintenanceException::class, ExpenseException::class, FleetException::class, IllegalVehicleTransition::class,
        VehicleUnavailable::class, VehicleNotRentable::class, ReservationException::class, FineException::class, TransferException::class,
    ];

    /**
     * @template T
     *
     * @param  Closure(): T  $action
     * @return T
     *
     * @throws Halt
     */
    public static function run(Closure $action): mixed
    {
        try {
            return $action();
        } catch (Throwable $exception) {
            foreach (self::BUSINESS_REFUSALS as $refusal) {
                if ($exception instanceof $refusal) {
                    Notification::make()->danger()->title($exception->getMessage())->persistent()->send();

                    throw (new Halt)->rollBackDatabaseTransaction();
                }
            }

            throw $exception;
        }
    }
}
