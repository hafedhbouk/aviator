<?php

declare(strict_types=1);

namespace App\Domain\Crm\Actions;

use App\Domain\Crm\CustomerRecordAccess;
use App\Domain\Crm\CustomerSegments;
use App\Domain\Crm\Exceptions\CrmException;
use App\Enums\CustomerSegment;
use App\Models\Customer;
use App\Models\CustomerFollowUp;
use App\Models\User;
use App\Support\Authorization\Permission;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * Programmation d'un rappel de suivi (K-17) : texte court, responsable, date.
 *
 * - Pour un client : depuis sa fiche, par tout utilisateur qui peut l'ouvrir (D60), refus
 *   journalisé ; responsable parmi les utilisateurs actifs qui voient les noms des clients.
 * - Pour un segment (« relancer les inactifs ») : super admin seul (D15), responsable parmi
 *   les utilisateurs qui ont accès aux segments, puisque le rappel renvoie à leur liste.
 * - Aucune notification au responsable : le rappel s'affiche dans « Suivi clients ».
 */
final class ScheduleFollowUp
{
    public const MAX_NOTE = 255;

    public function __construct(private readonly CustomerRecordAccess $records) {}

    /**
     * @param  array<string, mixed>  $data  note, assigned_to, due_on
     *
     * @throws CrmException|ValidationException
     */
    public function forCustomer(Customer $customer, array $data, User $actor): CustomerFollowUp
    {
        if (! $actor->is_active || $actor->profile() === null || ! $this->records->allows($actor, $customer)) {
            throw CrmException::notAllowed('les rappels de ce client');
        }

        $values = $this->validate($data, $this->assignees());

        return CustomerFollowUp::query()->create($values + ['customer_id' => $customer->id, 'created_by' => $actor->id]);
    }

    /**
     * @param  array<string, mixed>  $data  note, assigned_to, due_on
     *
     * @throws CrmException|ValidationException
     */
    public function forSegment(CustomerSegment $segment, array $data, User $actor): CustomerFollowUp
    {
        if (! CustomerSegments::allowed($actor)) {
            throw CrmException::notAllowed('les segments de clients');
        }

        $values = $this->validate($data, $this->assignees(segments: true));

        return CustomerFollowUp::query()->create($values + ['segment' => $segment, 'created_by' => $actor->id]);
    }

    /**
     * Responsables possibles : utilisateurs actifs qui voient les noms des clients ; pour un
     * segment, ceux qui ont accès aux segments.
     *
     * @return Collection<int, User>
     */
    public function assignees(bool $segments = false): Collection
    {
        return User::query()->where('is_active', true)->orderBy('name')->get()
            ->filter(fn (User $user): bool => $segments
                ? CustomerSegments::allowed($user)
                : $user->checkPermissionTo(Permission::CustomersViewNames->value))
            ->values();
    }

    /**
     * @param  array<string, mixed>  $data
     * @param  Collection<int, User>  $assignees
     * @return array{note: string, assigned_to: int, due_on: string}
     */
    private function validate(array $data, Collection $assignees): array
    {
        $data['note'] = trim((string) ($data['note'] ?? ''));

        /** @var array{note: string, assigned_to: int, due_on: string} */
        return Validator::make($data, [
            'note' => ['required', 'string', 'max:'.self::MAX_NOTE],
            'assigned_to' => ['required', 'integer', Rule::in($assignees->modelKeys())],
            'due_on' => ['required', 'date', 'after_or_equal:today'],
        ], attributes: ['note' => 'rappel', 'assigned_to' => 'responsable', 'due_on' => 'date'])->validate();
    }
}
