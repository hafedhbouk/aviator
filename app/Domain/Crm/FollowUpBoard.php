<?php

declare(strict_types=1);

namespace App\Domain\Crm;

use App\Domain\Crm\Exceptions\CrmException;
use App\Models\CustomerFollowUp;
use App\Models\User;
use App\Policies\CustomerFollowUpPolicy;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;

/**
 * Bloc « Rappels de suivi (K-17) » de « Suivi clients » (BO-CRM) : rappels à faire de
 * l'utilisateur (assignés ou créés par lui ; tous pour le super admin), date la plus proche
 * d'abord, puis ceux cochés depuis 7 jours. Cocher et décocher : `toggle()`.
 */
final class FollowUpBoard
{
    public const DONE_DAYS = 7;

    public function __construct(private readonly CustomerFollowUpPolicy $policy) {}

    /**
     * @return Collection<int, CustomerFollowUp>
     */
    public function for(User $user): Collection
    {
        $pending = $this->visible($user)->whereNull('done_at')->orderBy('due_on')->orderBy('id')->get();
        $done = $this->visible($user)
            ->where('done_at', '>=', CarbonImmutable::now()->subDays(self::DONE_DAYS))
            ->latest('done_at')->latest('id')->get();

        return $pending->concat($done);
    }

    public function pendingCount(User $user): int
    {
        return $this->visible($user)->whereNull('done_at')->count();
    }

    /**
     * Coche ou décoche un rappel ; responsable, auteur ou super admin (policy).
     *
     * @throws CrmException
     */
    public function toggle(CustomerFollowUp $followUp, bool $done, User $actor): CustomerFollowUp
    {
        if (! $this->policy->update($actor, $followUp)) {
            throw CrmException::notAllowed('ce rappel');
        }

        $followUp->fill($done
            ? ['done_at' => $followUp->done_at ?? CarbonImmutable::now(), 'done_by' => $followUp->done_by ?? $actor->id]
            : ['done_at' => null, 'done_by' => null])->save();

        return $followUp;
    }

    /**
     * Ligne sous le texte : client (type) ou segment, responsable si ce n'est pas l'utilisateur.
     */
    public function details(CustomerFollowUp $followUp, User $user): string
    {
        $parts = [];

        if ($followUp->customer !== null) {
            $parts[] = $followUp->customer->displayName();
        } elseif ($followUp->segment !== null) {
            $parts[] = 'segment « '.$followUp->segment->label().' »';
        }

        if ($followUp->assigned_to !== $user->id) {
            $parts[] = 'responsable : '.($followUp->assignee->name ?? '—');
        }

        return implode(' · ', $parts);
    }

    /** « aujourd'hui », « 05/12 », « fait ». */
    public function when(CustomerFollowUp $followUp): string
    {
        return match (true) {
            $followUp->isDone() => 'fait',
            $followUp->due_on->isSameDay(CarbonImmutable::today()) => 'aujourd’hui',
            default => $followUp->due_on->format('d/m'),
        };
    }

    /**
     * @return Builder<CustomerFollowUp>
     */
    private function visible(User $user): Builder
    {
        return CustomerFollowUp::query()->with(['customer', 'assignee'])
            ->when(! CustomerFollowUpPolicy::seesAll($user), fn (Builder $query) => $query->where(fn (Builder $where) => $where
                ->where('assigned_to', $user->id)->orWhere('created_by', $user->id)));
    }
}
