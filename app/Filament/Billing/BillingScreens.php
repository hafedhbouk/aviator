<?php

namespace App\Filament\Billing;

use App\Domain\Billing\ElectronicInvoicing\ElectronicInvoicingDisabled;
use App\Domain\Billing\Exceptions\CashException;
use App\Domain\Billing\Exceptions\CreditNoteException;
use App\Domain\Billing\Exceptions\DepositException;
use App\Domain\Billing\Exceptions\InvoiceDraftException;
use App\Domain\Billing\Exceptions\InvoiceLockedException;
use App\Domain\Billing\Exceptions\InvoiceValidationException;
use App\Domain\Billing\Exceptions\PaymentException;
use App\Domain\Tax\Exceptions\TaxRuleUnavailable;
use App\Filament\Resources\Reservations\ReservationScreens;
use App\Models\User;
use App\Support\Money\UnsupportedCurrencyException;
use Closure;
use Filament\Notifications\Notification;
use Filament\Support\Exceptions\Halt;
use Throwable;

/**
 * Aides communes aux écrans de facturation (phase 6, lot L14) : refus métier affichés en
 * notification, la saisie restant à l'écran. Aucune règle ici : tout est décidé par
 * App\Domain\Billing.
 */
final class BillingScreens
{
    /** Refus métier de la facturation, affichables tels quels (aucune donnée client). */
    private const REFUSALS = [
        InvoiceDraftException::class, InvoiceValidationException::class, InvoiceLockedException::class, CreditNoteException::class,
        PaymentException::class, CashException::class, DepositException::class, ElectronicInvoicingDisabled::class,
        TaxRuleUnavailable::class, UnsupportedCurrencyException::class,
    ];

    /**
     * @template T
     *
     * @param  Closure(User): T  $action
     * @return T
     *
     * @throws Halt
     */
    public static function run(Closure $action): mixed
    {
        /** @var User $actor */
        $actor = auth()->user();

        try {
            return $action($actor);
        } catch (Throwable $exception) {
            if (self::isRefusal($exception)) {
                Notification::make()->danger()->title($exception->getMessage())->persistent()->send();

                throw (new Halt)->rollBackDatabaseTransaction();
            }

            throw $exception;
        }
    }

    /**
     * Action réussie, avec message de confirmation.
     *
     * @param  Closure(User): mixed  $action
     */
    public static function perform(Closure $action, string $success): mixed
    {
        $result = self::run($action);
        Notification::make()->success()->title($success)->send();

        return $result;
    }

    public static function isRefusal(Throwable $exception): bool
    {
        foreach (self::REFUSALS as $refusal) {
            if ($exception instanceof $refusal) {
                return true;
            }
        }

        return ReservationScreens::isRefusal($exception);
    }
}
