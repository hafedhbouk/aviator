<?php

declare(strict_types=1);

namespace App\Domain\Crm;

use App\Enums\ApprovalStatus;
use App\Enums\ApprovalType;
use App\Enums\RecommendationLevel;
use App\Enums\RecommendationStatus;
use App\Models\ApprovalRequest;
use App\Models\Customer;
use App\Models\CustomerRecommendation;
use App\Models\User;
use App\Support\Authorization\Permission;
use Illuminate\Database\Eloquent\Builder;

/**
 * Page « Recommandations et liste noire » (BO-Recos, K-08 à K-11, RG-15, RG-16) :
 * répartition des clients par niveau, demandes en attente du super admin (proposition de
 * liste noire, dérogation pour une réservation ou un contrat), dernières recommandations
 * des 4 agences. Niveaux : mêmes règles que CustomerRiskGate (proposition en attente
 * comptée en vigilance, Q65 ; sans recommandation : Standard).
 */
final class RecommendationBoard
{
    /** Demandes traitées sur cette page (les autres restent dans la file du tableau de bord). */
    public const DECISION_TYPES = [ApprovalType::Blacklist, ApprovalType::BlacklistOverride];

    public function __construct(private readonly CustomerRiskGate $risk) {}

    /**
     * @return array<string, int> nombre de clients par niveau (valeur de RecommendationLevel)
     */
    public function distribution(): array
    {
        $counts = array_fill_keys(array_map(fn (RecommendationLevel $level): string => $level->value, RecommendationLevel::cases()), 0);

        foreach ($this->risk->levels() as $level) {
            $counts[$level->value]++;
        }

        $others = array_sum($counts) - $counts[RecommendationLevel::Standard->value];
        $counts[RecommendationLevel::Standard->value] = max(0, Customer::query()->count() - $others);

        return $counts;
    }

    /**
     * Demandes en attente traitées ici, des plus anciennes aux plus récentes ; super admin
     * seul (`approvals.decide`, Q52).
     *
     * @return Builder<ApprovalRequest>
     */
    public function pendingDecisions(User $user): Builder
    {
        return ApprovalRequest::query()->withoutGlobalScopes()
            ->when(! $user->hasPermissionTo(Permission::ApprovalsDecide->value), fn (Builder $query) => $query->whereKey([]))
            ->whereIn('type', array_map(fn (ApprovalType $type): string => $type->value, self::DECISION_TYPES))
            ->where('status', ApprovalStatus::Pending->value)
            ->oldest('created_at');
    }

    /**
     * Dernières recommandations effectives, toutes agences (K-10), les plus récentes d'abord.
     *
     * @return Builder<CustomerRecommendation>
     */
    public function latest(): Builder
    {
        return CustomerRecommendation::query()
            ->with(['customer', 'agency'])
            ->where('status', RecommendationStatus::Effective->value)
            ->latest('created_at')->latest('id');
    }
}
