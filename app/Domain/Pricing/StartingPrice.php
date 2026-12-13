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
        if ($categoryIds === []) {
            return [];
        }

        $date = $from->toDateString();

        /** @var Collection<int, RatePlan> $plans */
        $plans = RatePlan::query()
            ->with('lines')
            ->whereIn('vehicle_category_id', $categoryIds)
            ->where('is_active', true)
            ->where(fn ($query) => $query->whereNull('valid_to')->orWhere('valid_to', '>=', $date))
            ->whereHas('season', fn ($query) => $query->where('ends_on', '>=', $date))
            ->where(fn ($query) => $query->whereNull('agency_id')->orWhere('agency_id', $agencyId))
            ->get();

        $prices = [];

        foreach ($plans->groupBy('vehicle_category_id') as $categoryId => $categoryPlans) {
            $lowest = null;

            foreach ($categoryPlans->groupBy('season_id') as $seasonPlans) {
                $own = $seasonPlans->where('agency_id', $agencyId);

                foreach ($own->isNotEmpty() ? $own : $seasonPlans->whereNull('agency_id') as $plan) {
                    foreach ($plan->lines as $line) {
                        if ($lowest === null || $line->daily_amount->isLessThan($lowest)) {
                            $lowest = $line->daily_amount;
                        }
                    }
                }
            }

            if ($lowest !== null) {
                $prices[(int) $categoryId] = $lowest;
            }
        }

        return $prices;
    }
}
