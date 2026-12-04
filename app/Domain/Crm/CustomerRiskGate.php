<?php

declare(strict_types=1);

namespace App\Domain\Crm;

use App\Domain\Crm\Exceptions\CustomerBlocked;
use App\Enums\ApprovalStatus;
use App\Enums\ApprovalType;
use App\Enums\RecommendationLevel;
use App\Enums\RecommendationStatus;
use App\Models\ApprovalRequest;
use App\Models\Customer;
use App\Models\CustomerRecommendation;
use App\Models\Driver;
use Illuminate\Database\Eloquent\Builder;

/**
 * Niveau de risque d'un client, valable dans **toutes** les agences (K-10, K-11,
 * RG-15, scénario 14) : celui de sa dernière recommandation effective. La création
 * d'une réservation (lot L11) et d'un contrat (phase 5) appellent assertCanRent().
 *
 * Proposition de liste noire en attente (D61, Q65) : le client est affiché et traité en
 * « vigilance » (alerte, sans blocage) tant que le super admin n'a pas décidé, sauf s'il
 * est déjà sur liste noire. Seule une liste noire effective bloque.
 */
final class CustomerRiskGate
{
    /**
     * Niveau affiché et appliqué : dernière recommandation effective, ou vigilance pendant
     * une proposition de liste noire.
     */
    public function levelOf(Customer $customer): ?RecommendationLevel
    {
        $effective = $this->effectiveLevelOf($customer);

        if ($effective !== RecommendationLevel::Blacklist && $this->pendingProposal($customer) !== null) {
            return RecommendationLevel::Watch;
        }

        return $effective;
    }

    /**
     * Niveau de la dernière recommandation effective, sans tenir compte des propositions.
     */
    public function effectiveLevelOf(Customer $customer): ?RecommendationLevel
    {
        return $this->latestEffective($customer)?->level;
    }

    public function latestEffective(Customer $customer): ?CustomerRecommendation
    {
        return CustomerRecommendation::query()
            ->where('customer_id', $customer->id)
            ->where('status', RecommendationStatus::Effective->value)
            ->latest('created_at')->latest('id')
            ->first();
    }

    /**
     * Proposition de liste noire dont la demande d'approbation attend la décision du
     * super admin (toutes agences : l'alerte vaut dans tout le réseau, K-10).
     */
    public function pendingProposal(Customer $customer): ?CustomerRecommendation
    {
        return CustomerRecommendation::query()
            ->where('customer_id', $customer->id)
            ->where('status', RecommendationStatus::Proposed->value)
            ->whereIn('approval_request_id', $this->pendingRequestIds())
            ->latest('id')
            ->first();
    }

    /**
     * Recommandation à l'origine de l'alerte (vigilance ou liste noire) : proposition en
     * attente, ou dernière recommandation effective.
     */
    public function alertOf(Customer $customer): ?CustomerRecommendation
    {
        $level = $this->levelOf($customer);

        if (! in_array($level, [RecommendationLevel::Watch, RecommendationLevel::Blacklist], true)) {
            return null;
        }

        $effective = $this->latestEffective($customer);

        return $effective?->level === $level ? $effective : $this->pendingProposal($customer);
    }

    /**
     * Niveaux de plusieurs clients (carnet, statistiques de BO-Recos), mêmes règles que
     * levelOf() ; un client absent du tableau n'a aucune recommandation (Standard).
     *
     * @param  list<int>|null  $customerIds  null : tous les clients
     * @return array<int, RecommendationLevel>
     */
    public function levels(?array $customerIds = null): array
    {
        $levels = [];

        CustomerRecommendation::query()
            ->where('status', RecommendationStatus::Effective->value)
            ->when($customerIds !== null, fn ($query) => $query->whereIn('customer_id', $customerIds))
            ->orderBy('created_at')->orderBy('id')
            ->get(['id', 'customer_id', 'level', 'created_at'])
            ->each(function (CustomerRecommendation $recommendation) use (&$levels): void {
                $levels[$recommendation->customer_id] = $recommendation->level;
            });

        CustomerRecommendation::query()
            ->where('status', RecommendationStatus::Proposed->value)
            ->whereIn('approval_request_id', $this->pendingRequestIds())
            ->when($customerIds !== null, fn ($query) => $query->whereIn('customer_id', $customerIds))
            ->pluck('customer_id')
            ->each(function (int $customerId) use (&$levels): void {
                if (($levels[$customerId] ?? null) !== RecommendationLevel::Blacklist) {
                    $levels[$customerId] = RecommendationLevel::Watch;
                }
            });

        return $levels;
    }

    public function isBlacklisted(Customer $customer): bool
    {
        return $this->effectiveLevelOf($customer) === RecommendationLevel::Blacklist;
    }

    /**
     * Client à surveiller : bandeau d'alerte au comptoir (parcours P1), sans blocage ;
     * compris la proposition de liste noire en attente (Q65).
     */
    public function isWatched(Customer $customer): bool
    {
        return $this->levelOf($customer) === RecommendationLevel::Watch;
    }

    /**
     * Conducteur rattaché à un client sur liste noire (Q48), autre que `$except` : même
     * permis ou même pièce d'identité qu'un conducteur ou une fiche client sur liste
     * noire, par empreinte (jamais par le nom).
     */
    public function isDriverBlacklisted(Driver $driver, ?int $except = null): bool
    {
        $customerIds = Driver::query()
            ->where('license_hash', $driver->license_hash)
            ->when($driver->id_document_hash !== null, fn ($query) => $query->orWhere('id_document_hash', $driver->id_document_hash))
            ->pluck('customer_id');

        if ($driver->id_document_hash !== null) {
            $customerIds = $customerIds->merge(Customer::query()->withoutGlobalScopes()->where('id_document_hash', $driver->id_document_hash)->pluck('id'));
        }

        return Customer::query()->withoutGlobalScopes()
            ->whereIn('id', $customerIds->push($driver->customer_id)->unique()->reject(fn ($id): bool => $id === $except)->values())
            ->get()
            ->contains(fn (Customer $customer): bool => $this->isBlacklisted($customer));
    }

    /**
     * @throws CustomerBlocked client sur liste noire, sans motif (D36 : aucune
     *                         dérogation avant la phase 5)
     */
    public function assertCanRent(Customer $customer): void
    {
        if ($this->isBlacklisted($customer)) {
            throw CustomerBlocked::blacklisted();
        }
    }

    /**
     * Fiche importée sans pièce ni permis (D63) : aucune location tant qu'elle n'est pas
     * complétée (condition de D40), quelle que soit la dérogation.
     *
     * @throws CustomerBlocked
     */
    public function assertComplete(Customer $customer): void
    {
        if ($customer->needs_completion) {
            throw CustomerBlocked::incomplete();
        }
    }

    /**
     * Demandes de mise sur liste noire en attente, toutes agences.
     *
     * @return Builder<ApprovalRequest>
     */
    private function pendingRequestIds(): Builder
    {
        return ApprovalRequest::query()->withoutGlobalScopes()
            ->select('id')
            ->where('type', ApprovalType::Blacklist->value)
            ->where('status', ApprovalStatus::Pending->value);
    }
}
