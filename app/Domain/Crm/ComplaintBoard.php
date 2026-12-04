<?php

declare(strict_types=1);

namespace App\Domain\Crm;

use App\Enums\ComplaintStatus;
use App\Models\Complaint;
use App\Support\Ui\Format;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;

/**
 * Bloc « Réclamations (K-15) » de « Suivi clients » (BO-CRM), dans la portée de
 * l'utilisateur (RG-13, AgencyScope) : réclamations à traiter (échéance la plus proche
 * d'abord, en retard signalées), puis les dernières traitées ; délai moyen de traitement.
 *
 * Délai d'une réclamation : de son ouverture (`created_at`) à son traitement
 * (`resolved_at`). Par réclamation, en jours de calendrier (« le jour même », « en 1 jour ») ;
 * délai moyen : moyenne des durées exactes, en jours à une décimale, sur les réclamations
 * traitées des 12 derniers mois.
 */
final class ComplaintBoard
{
    public const RESOLVED_SHOWN = 10;

    public const AVERAGE_MONTHS = 12;

    /**
     * @return Collection<int, Complaint>
     */
    public function pending(): Collection
    {
        return $this->query()
            ->whereIn('status', array_map(fn (ComplaintStatus $status): string => $status->value, ComplaintStatus::pending()))
            ->orderBy('id')
            ->get()
            // Échéance la plus proche d'abord, sans échéance en dernier (aucun tri SQL brut).
            ->sortBy(fn (Complaint $complaint): string => $complaint->due_on?->toDateString() ?? '9999-12-31', SORT_STRING)
            ->values();
    }

    /**
     * @return Collection<int, Complaint>
     */
    public function recentlyResolved(int $limit = self::RESOLVED_SHOWN): Collection
    {
        return $this->query()
            ->where('status', ComplaintStatus::Resolved->value)
            ->latest('resolved_at')->latest('id')
            ->limit($limit)
            ->get();
    }

    public function openCount(): int
    {
        return $this->query()->whereIn('status', array_map(fn (ComplaintStatus $status): string => $status->value, ComplaintStatus::pending()))->count();
    }

    public function overdueCount(): int
    {
        return $this->query()
            ->whereIn('status', array_map(fn (ComplaintStatus $status): string => $status->value, ComplaintStatus::pending()))
            ->whereDate('due_on', '<', CarbonImmutable::today())
            ->count();
    }

    /**
     * Délai moyen de traitement, en jours à une décimale ; null sans réclamation traitée.
     */
    public function averageDelayDays(): ?BigDecimal
    {
        $resolved = $this->query()
            ->where('status', ComplaintStatus::Resolved->value)
            ->whereNotNull('resolved_at')
            ->where('resolved_at', '>=', CarbonImmutable::now()->subMonths(self::AVERAGE_MONTHS))
            ->get(['id', 'created_at', 'resolved_at']);

        if ($resolved->isEmpty()) {
            return null;
        }

        $seconds = $resolved->sum(fn (Complaint $complaint): int => max(0, (int) $complaint->created_at->diffInSeconds($complaint->resolved_at, true)));

        return BigDecimal::of($seconds)->dividedBy(86400 * $resolved->count(), 1, RoundingMode::HalfUp);
    }

    public function averageDelayLabel(): string
    {
        $days = $this->averageDelayDays();

        return $days === null ? 'aucune réclamation traitée sur 12 mois' : 'délai moyen de traitement : '.self::days($days);
    }

    /**
     * Ligne d'état sous l'objet : agence, ouverture, responsable ; échéance ou délai.
     */
    public function details(Complaint $complaint): string
    {
        $parts = [$complaint->agency?->name];

        if ($complaint->status === ComplaintStatus::Resolved) {
            $delay = $this->delayOf($complaint);
            $parts[] = $delay === 'le jour même'
                ? 'traitée le jour même, le '.Format::date($complaint->resolved_at)
                : 'traitée '.$delay.' le '.Format::date($complaint->resolved_at);
        } else {
            $parts[] = 'ouverte le '.Format::date($complaint->created_at);
            $parts[] = 'responsable : '.($complaint->assignee->name ?? 'à désigner');

            if ($complaint->due_on !== null) {
                $parts[] = ($complaint->isOverdue() ? 'en retard, échéance le ' : 'échéance le ').Format::date($complaint->due_on);
            }
        }

        return collect($parts)->filter()->implode(' · ');
    }

    /** « le jour même », « en 1 jour », « en 3 jours » (jours de calendrier, Africa/Tunis). */
    public function delayOf(Complaint $complaint): string
    {
        if ($complaint->resolved_at === null) {
            return '';
        }

        $days = (int) $complaint->created_at->startOfDay()->diffInDays($complaint->resolved_at->startOfDay(), true);

        return match ($days) {
            0 => 'le jour même',
            1 => 'en 1 jour',
            default => "en {$days} jours",
        };
    }

    private static function days(BigDecimal $days): string
    {
        $text = str_replace('.', ',', (string) $days);

        return $days->isGreaterThan(1) ? "{$text} jours" : "{$text} jour";
    }

    /**
     * @return Builder<Complaint>
     */
    private function query(): Builder
    {
        return Complaint::query()->with(['customer', 'agency', 'assignee']);
    }
}
