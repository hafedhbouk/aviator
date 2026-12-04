<?php

declare(strict_types=1);

namespace App\Domain\Crm\Actions;

use App\Domain\Crm\ComplaintAssignees;
use App\Domain\Crm\Exceptions\CrmException;
use App\Enums\ComplaintStatus;
use App\Models\Complaint;
use App\Models\CustomerInteraction;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * Traitement d'une réclamation (K-15) : statut, responsable, échéance.
 *
 * - Dans l'agence de la réclamation seulement (RG-13) ; le super admin et l'admin partout.
 * - « Traitée » exige la suite donnée, inscrite sur l'interaction d'origine (K-14) et datée
 *   (`resolved_at`) : le délai de traitement se calcule de l'ouverture à cette date.
 * - Rouvrir une réclamation traitée efface la date de traitement ; la suite donnée reste
 *   sur l'interaction jusqu'au prochain traitement.
 * - Aucun texte dans les journaux (RG-20) : l'audit ne garde que les identifiants, le
 *   statut, le responsable et l'échéance.
 */
final class UpdateComplaint
{
    public const MIN_RESOLUTION = 5;

    public function __construct(private readonly ComplaintAssignees $assignees) {}

    /**
     * @param  array<string, mixed>  $data  status, assigned_to, due_on, resolution
     *
     * @throws CrmException|ValidationException
     */
    public function handle(Complaint $complaint, array $data, User $actor): Complaint
    {
        if (! $actor->is_active || ! $this->assignees->canHandle($actor, $complaint->agency_id)) {
            throw CrmException::notAllowed('cette réclamation');
        }

        $values = $this->validate($data, $complaint);
        $status = ComplaintStatus::from($values['status']);

        return DB::transaction(function () use ($complaint, $values, $status): Complaint {
            /** @var Complaint $locked */
            $locked = Complaint::query()->lockForUpdate()->findOrFail($complaint->id);

            $resolvedAt = match (true) {
                $status !== ComplaintStatus::Resolved => null,
                $locked->status === ComplaintStatus::Resolved => $locked->resolved_at,
                default => CarbonImmutable::now(),
            };

            $locked->fill([
                'status' => $status,
                'assigned_to' => $values['assigned_to'] ?? null,
                'due_on' => $values['due_on'] ?? null,
                'resolved_at' => $resolvedAt,
            ])->save();

            $resolution = trim((string) ($values['resolution'] ?? ''));

            if ($status === ComplaintStatus::Resolved && $resolution !== '' && $locked->interaction_id !== null) {
                CustomerInteraction::query()->whereKey($locked->interaction_id)->firstOrFail()
                    ->fill(['follow_up' => $resolution])->save();
            }

            return $locked;
        });
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array{status: string, assigned_to?: int|null, due_on?: string|null, resolution?: string|null}
     */
    private function validate(array $data, Complaint $complaint): array
    {
        $resolving = ($data['status'] ?? null) === ComplaintStatus::Resolved->value;

        /** @var array{status: string, assigned_to?: int|null, due_on?: string|null, resolution?: string|null} */
        return Validator::make($data, [
            'status' => ['required', Rule::enum(ComplaintStatus::class)],
            'assigned_to' => ['nullable', 'integer', Rule::in($this->assignees->for($complaint->agency_id)->modelKeys())],
            'due_on' => ['nullable', 'date'],
            'resolution' => [
                Rule::requiredIf($resolving && $complaint->status !== ComplaintStatus::Resolved),
                'nullable', 'string', 'min:'.self::MIN_RESOLUTION, 'max:'.RecordInteraction::MAX_FOLLOW_UP,
            ],
        ], attributes: [
            'status' => 'statut', 'assigned_to' => 'responsable', 'due_on' => 'échéance', 'resolution' => 'suite donnée',
        ])->validate();
    }
}
