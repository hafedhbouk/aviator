<?php

declare(strict_types=1);

namespace App\Domain\Maintenance\Actions;

use App\Domain\Maintenance\Exceptions\MaintenanceException;
use App\Enums\IncidentStatus;
use App\Enums\IncidentStepKind;
use App\Models\Incident;
use App\Models\IncidentStep;
use App\Models\User;
use App\Support\Files\PrivateFiles;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use InvalidArgumentException;

/**
 * Note une étape datée au journal d'un sinistre (avenant « Évolutions du parc », lot E5, D142) :
 * déclaration à l'assureur, passage de l'expert, devis, réparation, relance, indemnité… avec
 * une pièce facultative. Par l'agence tant que le sinistre est ouvert, par le siège jusqu'à la
 * clôture (policy). Les statuts du sinistre ne changent pas ici.
 */
final class RecordIncidentStep
{
    public const MAX_NOTE_LENGTH = 500;

    /**
     * @param  array<string, mixed>  $data  kind, occurred_on, note, file
     */
    public function handle(Incident $incident, array $data, User $actor): IncidentStep
    {
        $values = Validator::make($data, [
            'kind' => ['required', Rule::enum(IncidentStepKind::class)],
            'occurred_on' => ['required', 'date'],
            'note' => ['nullable', 'string', 'max:'.self::MAX_NOTE_LENGTH],
        ], [], ['kind' => 'étape', 'occurred_on' => 'date', 'note' => 'précision'])->validate();

        $day = CarbonImmutable::parse((string) $values['occurred_on'], (string) config('app.timezone'))->startOfDay();

        return DB::transaction(function () use ($incident, $values, $day, $data, $actor): IncidentStep {
            $locked = Incident::query()->withoutGlobalScopes()->lockForUpdate()->findOrFail($incident->id);

            if ($locked->status === IncidentStatus::Closed || ! ($actor->can('update', $locked) || $actor->can('settle', $locked))) {
                throw MaintenanceException::notAllowed('journal du sinistre');
            }

            $today = CarbonImmutable::today((string) config('app.timezone'));
            $occurred = $locked->occurred_at->timezone((string) config('app.timezone'))->startOfDay();

            if ($day->greaterThan($today) || $day->lessThan($occurred)) {
                throw ValidationException::withMessages(['occurred_on' => 'La date doit être comprise entre le jour du sinistre ('.$occurred->format('d/m/Y').') et aujourd\'hui.']);
            }

            $file = $data['file'] ?? null;
            if (is_array($file)) {
                $file = array_values($file)[0] ?? null;
            }

            $path = null;
            if (is_string($file) && $file !== '') {
                try {
                    $path = PrivateFiles::attach($file, "incidents/{$locked->id}/steps");
                } catch (InvalidArgumentException $exception) {
                    throw ValidationException::withMessages(['file' => $exception->getMessage()]);
                }
            }

            $note = trim((string) ($values['note'] ?? ''));

            return IncidentStep::query()->create([
                'incident_id' => $locked->id,
                'kind' => IncidentStepKind::from((string) $values['kind']),
                'occurred_on' => $day->toDateString(),
                'note' => $note === '' ? null : $note,
                'file_path' => $path,
                'created_by' => $actor->id,
            ]);
        });
    }
}
