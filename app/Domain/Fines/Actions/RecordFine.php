<?php

declare(strict_types=1);

namespace App\Domain\Fines\Actions;

use App\Domain\Fines\Exceptions\FineException;
use App\Domain\Fines\FineLookup;
use App\Enums\FineStatus;
use App\Models\Fine;
use App\Models\User;
use App\Models\Vehicle;
use App\Support\Files\PrivateFiles;
use App\Support\Money\AmountInput;
use App\Support\Sequences\SequenceAllocator;
use App\Support\Sequences\SequenceDefinition;
use App\Support\Sequences\SequencePeriod;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;
use InvalidArgumentException;

/**
 * Saisie d'un avis de contravention (avenant « Évolutions du parc », lot E6) par le siège :
 * numéro et autorité de l'avis, nature, date et heure, lieu, véhicule, montant, échéance de
 * paiement, avis scanné. Le contrat, l'agence et l'état de la recherche viennent de
 * FineLookup ; l'amende part « À traiter ». Un avis ne se saisit qu'une fois.
 */
final class RecordFine
{
    public const SEQUENCE_PREFIX = 'AM';

    public function __construct(
        private readonly SequenceAllocator $sequences,
        private readonly FineLookup $lookup,
    ) {}

    public static function sequence(): SequenceDefinition
    {
        return new SequenceDefinition(self::SEQUENCE_PREFIX, SequencePeriod::Year, 5);
    }

    /**
     * @param  array<string, mixed>  $data  notice_number, authority, nature, offence_at, location, vehicle_id, amount, due_on, file
     */
    public function handle(array $data, User $actor): Fine
    {
        if (! $actor->can('create', Fine::class)) {
            throw FineException::notAllowed('saisie d\'une amende');
        }

        $values = Validator::make($data, [
            'notice_number' => ['required', 'string', 'max:64'],
            'authority' => ['required', 'string', 'max:120'],
            'nature' => ['required', 'string', 'max:120'],
            'offence_at' => ['required', 'date'],
            'location' => ['nullable', 'string', 'max:255'],
            'vehicle_id' => ['required', 'integer', 'exists:vehicles,id'],
            'amount' => ['required', 'string', 'max:32'],
            'due_on' => ['required', 'date'],
        ], [], [
            'notice_number' => 'n° de l\'avis', 'authority' => 'autorité', 'nature' => 'infraction',
            'offence_at' => 'date et heure', 'location' => 'lieu', 'vehicle_id' => 'véhicule',
            'amount' => 'montant', 'due_on' => 'échéance',
        ])->validate();

        $timezone = (string) config('app.timezone');
        $offenceAt = CarbonImmutable::parse((string) $values['offence_at'], $timezone);
        $dueOn = CarbonImmutable::parse((string) $values['due_on'], $timezone)->startOfDay();

        if ($offenceAt->greaterThan(CarbonImmutable::now())) {
            throw FineException::offenceInFuture();
        }

        if ($dueOn->lessThan($offenceAt->timezone($timezone)->startOfDay())) {
            throw ValidationException::withMessages(['due_on' => 'L\'échéance ne peut pas précéder l\'infraction.']);
        }

        $amount = AmountInput::parse((string) $values['amount']);
        if ($amount === null || ! $amount->isPositive()) {
            throw ValidationException::withMessages(['amount' => 'Le montant doit être positif.']);
        }

        $notice = trim((string) $values['notice_number']);
        $existing = Fine::query()->withoutGlobalScopes()->where('notice_number', $notice)->value('number');
        if ($existing !== null) {
            throw FineException::duplicateNotice((string) $existing);
        }

        $vehicle = Vehicle::query()->withoutGlobalScopes()->findOrFail((int) $values['vehicle_id']);
        $match = $this->lookup->find($vehicle, $offenceAt);

        $this->sequences->prepare(self::sequence());

        return DB::transaction(function () use ($values, $notice, $offenceAt, $dueOn, $amount, $vehicle, $match, $data, $actor): Fine {
            $fine = Fine::query()->create([
                'number' => $this->sequences->next(self::sequence()),
                'notice_number' => $notice,
                'authority' => trim((string) $values['authority']),
                'nature' => trim((string) $values['nature']),
                'offence_at' => $offenceAt,
                'location' => self::nullable($values['location'] ?? null),
                'vehicle_id' => $vehicle->id,
                'plate_number' => $vehicle->plate_number,
                'amount' => $amount,
                'due_on' => $dueOn->toDateString(),
                'agency_id' => $match->agencyId,
                'contract_id' => $match->contract?->id,
                'match_state' => $match->state,
                'status' => FineStatus::Pending,
                'created_by' => $actor->id,
            ]);

            $file = $data['file'] ?? null;
            if (is_array($file)) {
                $file = array_values($file)[0] ?? null;
            }

            if (is_string($file) && $file !== '') {
                try {
                    $fine->forceFill(['file_path' => PrivateFiles::attach($file, "fines/{$fine->id}")])->save();
                } catch (InvalidArgumentException $exception) {
                    throw ValidationException::withMessages(['file' => $exception->getMessage()]);
                }
            }

            return $fine;
        });
    }

    private static function nullable(mixed $value): ?string
    {
        $value = trim((string) $value);

        return $value === '' ? null : $value;
    }
}
