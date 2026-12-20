<?php

declare(strict_types=1);

namespace App\Domain\Pricing;

use App\Models\RatePlan;
use App\Support\Money\Money;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;

/**
 * Prix « à partir de » d'une catégorie dans une agence (L-06, C-Accueil), lu dans les
 * grilles (A-04) avec les mêmes priorités que RateResolver, sans aucun calcul dans la vue :
 *
 * - grilles actives de la catégorie, encore valides à partir de `$from`, dont la saison
 *   n'est pas terminée ;
 * - pour chaque saison, la grille de l'agence prime sur la grille commune (Q10) ;
 * - le prix retenu est le plus bas prix journalier HT de ces grilles, toutes tranches de
 *   durée comprises (tarif dégressif) : c'est un prix indicatif, le devis fait foi (RG-18).
 *
 * Une catégorie sans grille à venir n'a pas de prix : elle ne se réserve pas en ligne.
 * Nombre de requêtes indépendant du nombre de catégories.
 */
final class StartingPrice
{
    /**
     * @param  list<int>  $categoryIds
     * @return array<int, Money> identifiant de la catégorie => prix journalier HT le plus bas
     */
    public function forCategories(array $categoryIds, int $agencyId, CarbonImmutable $from): array
    {
        $prices = [];

        foreach ($this->plans($categoryIds, [$agencyId], $from)->groupBy('vehicle_category_id') as $categoryId => $plans) {
            $lowest = self::lowest($plans, $agencyId);

            if ($lowest !== null) {
                $prices[(int) $categoryId] = $lowest;
            }
        }

        return $prices;
    }

    /**
     * Prix d'une même catégorie dans plusieurs agences (page de la catégorie, lot S3).
     * Nombre de requêtes indépendant du nombre d'agences.
     *
     * @param  list<int>  $agencyIds
     * @return array<int, Money> identifiant de l'agence => prix journalier HT le plus bas
     */
    public function forAgencies(int $categoryId, array $agencyIds, CarbonImmutable $from): array
    {
        $plans = $agencyIds === [] ? new Collection : $this->plans([$categoryId], $agencyIds, $from);
        $prices = [];

        foreach ($agencyIds as $agencyId) {
            $lowest = self::lowest($plans, $agencyId);

            if ($lowest !== null) {
                $prices[$agencyId] = $lowest;
            }
        }

        return $prices;
    }

    /**
     * Prix de plusieurs catégories dans plusieurs agences (pied de page et liste des
     * véhicules du site, lots R1 et R3). Nombre de requêtes indépendant des deux nombres.
     *
     * @param  list<int>  $categoryIds
     * @param  list<int>  $agencyIds
     * @return array<int, array<int, Money>> catégorie => agence => prix journalier HT le plus bas
     */
    public function forCategoriesAndAgencies(array $categoryIds, array $agencyIds, CarbonImmutable $from): array
    {
        $plans = $agencyIds === [] ? new Collection : $this->plans($categoryIds, $agencyIds, $from);
        $prices = [];

        foreach ($plans->groupBy('vehicle_category_id') as $categoryId => $categoryPlans) {
            foreach ($agencyIds as $agencyId) {
                $lowest = self::lowest($categoryPlans, $agencyId);

                if ($lowest !== null) {
                    $prices[(int) $categoryId][$agencyId] = $lowest;
                }
            }
        }

        return $prices;
    }

    /**
     * Grilles communes et grilles des agences demandées, encore applicables à partir de `$from`.
     *
     * @param  list<int>  $categoryIds
     * @param  list<int>  $agencyIds
     * @return Collection<int, RatePlan>
     */
    private function plans(array $categoryIds, array $agencyIds, CarbonImmutable $from): Collection
    {
        if ($categoryIds === []) {
            return new Collection;
        }

        $date = $from->toDateString();

        return RatePlan::query()
            ->with('lines')
            ->whereIn('vehicle_category_id', $categoryIds)
            ->where('is_active', true)
            ->where(fn ($query) => $query->whereNull('valid_to')->orWhere('valid_to', '>=', $date))
            ->whereHas('season', fn ($query) => $query->where('ends_on', '>=', $date))
            ->where(fn ($query) => $query->whereNull('agency_id')->orWhereIn('agency_id', $agencyIds))
            ->get();
    }

    /**
     * Prix journalier le plus bas dans l'agence, parmi les grilles d'une catégorie.
     *
     * @param  Collection<int, RatePlan>  $plans
     */
    private static function lowest(Collection $plans, int $agencyId): ?Money
    {
        $lowest = null;

        foreach ($plans->groupBy('season_id') as $seasonPlans) {
            $own = $seasonPlans->where('agency_id', $agencyId);

            foreach ($own->isNotEmpty() ? $own : $seasonPlans->whereNull('agency_id') as $plan) {
                foreach ($plan->lines as $line) {
                    if ($lowest === null || $line->daily_amount->isLessThan($lowest)) {
                        $lowest = $line->daily_amount;
                    }
                }
            }
        }

        return $lowest;
    }
}
