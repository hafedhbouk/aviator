<?php

declare(strict_types=1);

namespace App\Domain\Rental\Actions;

use App\Domain\Availability\Actions\CloseReservation;
use App\Domain\Availability\Actions\SaveReservation;
use App\Domain\Availability\Exceptions\ReservationException;
use App\Domain\Availability\Period;
use App\Domain\Rental\Exceptions\ContractException;
use App\Enums\CustomerRequestStatus;
use App\Enums\CustomerRequestType;
use App\Enums\ReservationStatus;
use App\Models\Contract;
use App\Models\ContractExtension;
use App\Models\CustomerAccount;
use App\Models\CustomerRequest;
use App\Models\Reservation;
use App\Models\User;
use App\Notifications\Client\ReservationUpdateNotification;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Décision de l'agence sur une demande de l'espace client (D116) : prolongation d'un contrat
 * (L-15) ; modification ou annulation d'une réservation demandée après le délai en ligne
 * (L-11, lot L9).
 *
 * - Accepter : l'action de prolongation du comptoir (ExtendContract) jusqu'à la date
 *   demandée, sans remise : disponibilité contrôlée sous verrou, prix recalculé au tarif
 *   figé du contrat (D48). Véhicule pris entre-temps : refus d'ExtendContract, la demande
 *   reste ouverte.
 * - Refuser : motif obligatoire, gardé au back-office ; le client reçoit un texte générique.
 * - Modification acceptée : nouvelles dates et options par l'action du comptoir
 *   (SaveReservation::handle, remise et approbations gardées ; demande en attente :
 *   changeOnline) ; capacité contrôlée sous verrou, prix recalculé. Indisponible : refus de
 *   l'action, la demande reste ouverte.
 * - Annulation acceptée : CloseReservation::cancel, motif « Annulation demandée en ligne ».
 * Droits : ceux de la prolongation (mise à jour du contrat, agence du contrat) ou de la
 * modification de la réservation (agence de départ).
 */
final class ReviewCustomerRequest
{
    public const CANCEL_REASON = 'Annulation demandée en ligne par le client';

    public function __construct(private readonly ExtendContract $extend) {}

    public function acceptExtension(CustomerRequest $request, User $actor): ContractExtension
    {
        $contract = $this->contract($request, $actor);

        $extension = DB::transaction(function () use ($request, $contract, $actor): ContractExtension {
            $locked = $this->lockOpen($request);
            $endsAt = $locked->requestedEndsAt() ?? throw ValidationException::withMessages(['ends_at' => 'Date de retour demandée introuvable.']);

            $extension = $this->extend->handle($contract, [
                'ends_at' => $endsAt->timezone((string) config('app.timezone'))->format('Y-m-d H:i'),
            ], $actor);

            $locked->forceFill([
                'status' => CustomerRequestStatus::Accepted,
                'handled_by' => $actor->id,
                'handled_at' => CarbonImmutable::now(),
            ])->save();

            return $extension;
        });

        $this->notify($request, $contract, ReservationUpdateNotification::EXTENSION_ACCEPTED);

        return $extension;
    }

    public function acceptChange(CustomerRequest $request, User $actor): Reservation
    {
        $reservation = $this->reservation($request, $actor, CustomerRequestType::Change);

        $changed = DB::transaction(function () use ($request, $reservation, $actor): Reservation {
            $locked = $this->lockOpen($request);
            $startsAt = self::date($locked->payload['new_starts_at'] ?? null);
            $endsAt = self::date($locked->payload['new_ends_at'] ?? null);

            if ($startsAt === null || $endsAt === null) {
                throw ValidationException::withMessages(['starts_at' => 'Dates demandées introuvables.']);
            }

            $options = [];
            foreach ((array) ($locked->payload['options'] ?? []) as $optionId => $quantity) {
                if (is_numeric($optionId) && is_numeric($quantity) && (int) $quantity > 0) {
                    $options[(int) $optionId] = (int) $quantity;
                }
            }

            $saved = $reservation->status === ReservationStatus::Pending
                ? app(SaveReservation::class)->changeOnline($reservation, new Period($startsAt, $endsAt), $options)
                : app(SaveReservation::class)->handle($reservation, [
                    'starts_at' => $startsAt->timezone((string) config('app.timezone'))->format('Y-m-d H:i'),
                    'ends_at' => $endsAt->timezone((string) config('app.timezone'))->format('Y-m-d H:i'),
                    'options' => $options,
                ], $actor);

            $this->close($locked, CustomerRequestStatus::Accepted, $actor);

            return $saved;
        });

        $this->notifyReservation($request, $changed, ReservationUpdateNotification::CHANGE_ACCEPTED);

        return $changed;
    }

    public function acceptCancel(CustomerRequest $request, User $actor): Reservation
    {
        $reservation = $this->reservation($request, $actor, CustomerRequestType::Cancel);

        $cancelled = DB::transaction(function () use ($request, $reservation, $actor): Reservation {
            $locked = $this->lockOpen($request);
            $cancelled = app(CloseReservation::class)->cancel($reservation, self::CANCEL_REASON, $actor);
            $this->close($locked, CustomerRequestStatus::Accepted, $actor);

            return $cancelled;
        });

        $this->notifyReservation($request, $cancelled, ReservationUpdateNotification::CHANGE_ACCEPTED);

        return $cancelled;
    }

    public function refuse(CustomerRequest $request, string $reason, User $actor): CustomerRequest
    {
        $document = $request->type === CustomerRequestType::Extension
            ? $this->contract($request, $actor)
            : $this->reservation($request, $actor, $request->type);
        $reason = trim($reason);

        if (mb_strlen($reason) < CloseReservation::MIN_REASON_LENGTH) {
            throw ValidationException::withMessages(['reason' => 'Indiquez le motif du refus ('.CloseReservation::MIN_REASON_LENGTH.' caractères au moins).']);
        }

        $refused = DB::transaction(function () use ($request, $reason, $actor): CustomerRequest {
            $locked = $this->lockOpen($request);
            $locked->forceFill([
                'status' => CustomerRequestStatus::Refused,
                'handled_by' => $actor->id,
                'handled_at' => CarbonImmutable::now(),
                'refusal_reason' => $reason,
            ])->save();

            return $locked;
        });

        if ($document instanceof Contract) {
            $this->notify($request, $document, ReservationUpdateNotification::EXTENSION_REFUSED);
        } else {
            $this->notifyReservation($request, $document, ReservationUpdateNotification::CHANGE_REFUSED);
        }

        return $refused;
    }

    private function contract(CustomerRequest $request, User $actor): Contract
    {
        if ($request->type !== CustomerRequestType::Extension || $request->contract_id === null) {
            throw ContractException::invalidStatus($request->type->label(), 'prolongation');
        }

        $contract = Contract::query()->withoutGlobalScopes()->findOrFail($request->contract_id);

        if (! $actor->can('update', $contract)) {
            throw ContractException::notAllowed('ce contrat');
        }

        return $contract;
    }

    private function reservation(CustomerRequest $request, User $actor, CustomerRequestType $type): Reservation
    {
        if ($request->type !== $type || ! in_array($type, [CustomerRequestType::Change, CustomerRequestType::Cancel], true) || $request->reservation_id === null) {
            throw ReservationException::invalidStatus($request->type->label(), 'décision sur la demande');
        }

        $reservation = Reservation::query()->withoutGlobalScopes()->findOrFail($request->reservation_id);

        if (! $actor->can('update', $reservation)) {
            throw ReservationException::notAllowed('cette réservation');
        }

        if (! in_array($reservation->status, [ReservationStatus::Pending, ReservationStatus::Confirmed], true)) {
            throw ReservationException::invalidStatus($reservation->status->label(), 'décision sur la demande');
        }

        return $reservation;
    }

    private function close(CustomerRequest $locked, CustomerRequestStatus $status, User $actor): void
    {
        $locked->forceFill([
            'status' => $status,
            'handled_by' => $actor->id,
            'handled_at' => CarbonImmutable::now(),
        ])->save();
    }

    private static function date(mixed $value): ?CarbonImmutable
    {
        return is_string($value) && $value !== '' ? CarbonImmutable::parse($value) : null;
    }

    private function lockOpen(CustomerRequest $request): CustomerRequest
    {
        $locked = CustomerRequest::query()->withoutGlobalScopes()->lockForUpdate()->findOrFail($request->id);

        if ($locked->status !== CustomerRequestStatus::Open) {
            throw ContractException::invalidStatus($locked->status->label(), 'décision sur la demande');
        }

        return $locked;
    }

    private function notifyReservation(CustomerRequest $request, Reservation $reservation, string $event): void
    {
        CustomerAccount::query()->find($request->customer_account_id)
            ?->notify(new ReservationUpdateNotification($event, $reservation->number));
    }

    private function notify(CustomerRequest $request, Contract $contract, string $event): void
    {
        CustomerAccount::query()->find($request->customer_account_id)
            ?->notify(new ReservationUpdateNotification($event, $contract->number));
    }
}
