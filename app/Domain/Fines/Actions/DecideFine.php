<?php

declare(strict_types=1);

namespace App\Domain\Fines\Actions;

use App\Domain\Fines\Exceptions\FineException;
use App\Enums\ContractStatus;
use App\Enums\FineMatchState;
use App\Enums\FineStatus;
use App\Models\Contract;
use App\Models\Fine;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;

/**
 * Suite d'une amende (avenant « Évolutions du parc », lot E6), par le siège :
 *
 * - **décider** : conducteur désigné (décision enregistrée, sans document tant que le
 *   conseil juridique n'a pas répondu, Q134), à la charge d'Aviator, contestée, annulée ;
 *   la refacturation au client n'existe pas (Q135, bloquante) ;
 * - **rattacher** le contrat après vérification (ou « hors location ») tant que rien n'est
 *   décidé ;
 * - **noter le paiement** d'une amende à la charge d'Aviator.
 */
final class DecideFine
{
    public const MAX_NOTE_LENGTH = 500;

    /**
     * @param  array<string, mixed>  $data  status, note
     */
    public function decide(Fine $fine, array $data, User $actor): Fine
    {
        $values = Validator::make($data, [
            'status' => ['required', 'string'],
            'note' => ['nullable', 'string', 'max:'.self::MAX_NOTE_LENGTH],
        ], [], ['status' => 'décision', 'note' => 'précision'])->validate();

        return DB::transaction(function () use ($fine, $values, $actor): Fine {
            $locked = $this->lockFine($fine, $actor);
            $to = FineStatus::tryFrom((string) $values['status']);

            if ($to === null || ! in_array($to, $locked->status->decisions(), true)) {
                throw FineException::decisionNotAllowed($locked->status->label(), $to !== null ? $to->label() : (string) $values['status']);
            }

            if ($to === FineStatus::DriverDesignated && $locked->contract_id === null) {
                throw FineException::decisionNotAllowed($locked->status->label().' sans contrat', $to->label());
            }

            $note = trim((string) ($values['note'] ?? ''));
            $locked->forceFill([
                'status' => $to,
                'decision_note' => $note === '' ? null : $note,
                'decided_at' => CarbonImmutable::now(),
                'decided_by' => $actor->id,
            ])->save();

            return $locked;
        });
    }

    /**
     * Contrat retenu après vérification ; null : hors location (agence inchangée). Contrat
     * du même véhicule, parti au plus tard un jour après l'infraction et restitué au plus tôt
     * un jour avant : la vérification humaine tranche dans cette fenêtre.
     */
    public function assignContract(Fine $fine, ?int $contractId, User $actor): Fine
    {
        return DB::transaction(function () use ($fine, $contractId, $actor): Fine {
            $locked = $this->lockFine($fine, $actor);

            if (! in_array($locked->status, [FineStatus::Pending, FineStatus::Contested], true)) {
                throw FineException::contractLocked($locked->status->label());
            }

            if ($contractId === null) {
                $locked->forceFill(['contract_id' => null, 'match_state' => FineMatchState::OutOfRental])->save();

                return $locked;
            }

            $contract = Contract::query()->withoutGlobalScopes()->find($contractId);
            $at = $locked->offence_at;

            if ($contract === null || $contract->vehicle_id !== $locked->vehicle_id || $contract->status === ContractStatus::Cancelled
                || $contract->departed_at === null
                || $contract->departed_at->greaterThan($at->addDay())
                || ($contract->returned_at !== null && $contract->returned_at->lessThan($at->subDay()))) {
                throw FineException::contractMismatch();
            }

            $locked->forceFill(['contract_id' => $contract->id, 'agency_id' => $contract->agency_id, 'match_state' => FineMatchState::Found])->save();

            return $locked;
        });
    }

    public function markPaid(Fine $fine, string $paidOn, User $actor): Fine
    {
        $values = Validator::make(['paid_on' => $paidOn], ['paid_on' => ['required', 'date', 'before_or_equal:today']], [], ['paid_on' => 'date du paiement'])->validate();

        return DB::transaction(function () use ($fine, $values, $actor): Fine {
            $locked = $this->lockFine($fine, $actor);

            if ($locked->status !== FineStatus::ChargedToAviator) {
                throw FineException::notPayable($locked->status->label());
            }

            $locked->forceFill(['status' => FineStatus::Paid, 'paid_on' => CarbonImmutable::parse((string) $values['paid_on'])->toDateString()])->save();

            return $locked;
        });
    }

    private function lockFine(Fine $fine, User $actor): Fine
    {
        $locked = Fine::query()->withoutGlobalScopes()->lockForUpdate()->findOrFail($fine->id);

        if (! $actor->can('update', $locked)) {
            throw FineException::notAllowed('suite de l\'amende');
        }

        return $locked;
    }
}
