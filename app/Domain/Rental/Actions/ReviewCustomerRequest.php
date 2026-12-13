<?php

declare(strict_types=1);

namespace App\Domain\Rental\Actions;

use App\Domain\Availability\Actions\CloseReservation;
use App\Domain\Rental\Exceptions\ContractException;
use App\Enums\CustomerRequestStatus;
use App\Enums\CustomerRequestType;
use App\Models\Contract;
use App\Models\ContractExtension;
use App\Models\CustomerAccount;
use App\Models\CustomerRequest;
use App\Models\User;
use App\Notifications\Client\ReservationUpdateNotification;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Décision de l'agence sur une demande de prolongation de l'espace client (L-15, D116).
 *
 * - Accepter : l'action de prolongation du comptoir (ExtendContract) jusqu'à la date
 *   demandée, sans remise : disponibilité contrôlée sous verrou, prix recalculé au tarif
 *   figé du contrat (D48). Véhicule pris entre-temps : refus d'ExtendContract, la demande
 *   reste ouverte.
 * - Refuser : motif obligatoire, gardé au back-office ; le client reçoit un texte générique.
 * Droits : ceux de la prolongation (mise à jour du contrat, agence du contrat).
 */
final class ReviewCustomerRequest
{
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

    public function refuse(CustomerRequest $request, string $reason, User $actor): CustomerRequest
    {
        $contract = $this->contract($request, $actor);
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

        $this->notify($request, $contract, ReservationUpdateNotification::EXTENSION_REFUSED);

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

    private function lockOpen(CustomerRequest $request): CustomerRequest
    {
        $locked = CustomerRequest::query()->withoutGlobalScopes()->lockForUpdate()->findOrFail($request->id);

        if ($locked->status !== CustomerRequestStatus::Open) {
            throw ContractException::invalidStatus($locked->status->label(), 'décision sur la demande');
        }

        return $locked;
    }

    private function notify(CustomerRequest $request, Contract $contract, string $event): void
    {
        CustomerAccount::query()->find($request->customer_account_id)
            ?->notify(new ReservationUpdateNotification($event, $contract->number));
    }
}
