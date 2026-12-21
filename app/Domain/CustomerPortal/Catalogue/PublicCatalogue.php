<?php

declare(strict_types=1);

namespace App\Domain\CustomerPortal\Catalogue;

use App\Domain\Pricing\StartingPrice;
use App\Domain\Setup\CategoryRules;
use App\Enums\VehicleStatus;
use App\Models\Agency;
use App\Models\Vehicle;
use App\Models\VehicleCategory;
use App\Support\Agency\AgencyScope;
use App\Support\Files\PublicFiles;
use App\Support\Money\Money;
use App\Support\Ui\VehicleIllustration;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Collection;

/**
 * Catalogue public de l'espace client (L-06, C-Accueil), lu sans compte connecté.
 *
 * - Agences : les agences actives, par nom ; désignées par leur code.
 * - Catégories d'une agence : catégorie active, au moins un véhicule de la catégorie
 *   localisé dans l'agence et encore au parc, et un prix « à partir de » dans les
 *   grilles (StartingPrice). Une catégorie sans prix ne se réserve pas : elle est absente.
 * - Aucune donnée client, aucun véhicule précis, aucun nombre de véhicules affiché.
 */
final class PublicCatalogue
{
    public function __construct(private readonly StartingPrice $prices) {}

    /**
     * @return list<CatalogueAgency>
     */
    public function agencies(): array
    {
        return Agency::query()
            ->where('is_active', true)
            ->orderBy('name')
            ->get()
            ->map(self::presentAgency(...))
            ->values()
            ->all();
    }

    /**
     * Agence demandée par son code (casse ignorée), sinon la première agence active.
     */
    public function agency(?string $code): ?CatalogueAgency
    {
        $agencies = $this->agencies();

        return self::withCode($agencies, $code) ?? $agencies[0] ?? null;
    }

    /**
     * Agence active de ce code exactement (casse ignorée), sans agence de repli.
     */
    public function findAgency(string $code): ?CatalogueAgency
    {
        return self::withCode($this->agencies(), $code);
    }

    /**
     * Page d'une catégorie (lot S3) : active, avec un véhicule au parc et un prix dans au moins
     * une agence active ; sinon null, comme dans le catalogue de l'agence.
     */
    public function category(string $code, CarbonImmutable $today): ?CategorySheet
    {
        $category = VehicleCategory::query()->where('code', $code)->where('is_active', true)->first();

        if ($category === null) {
            return null;
        }

        $agencyIds = Vehicle::query()
            ->withoutGlobalScope(AgencyScope::class)
            ->where('vehicle_category_id', $category->id)
            ->where('status', '!=', VehicleStatus::Retired->value)
            ->distinct()
            ->pluck('current_agency_id');

        $agencies = Agency::query()->whereIn('id', $agencyIds)->where('is_active', true)->orderBy('name')->get();
        $prices = $this->prices->forAgencies($category->id, $agencies->map(fn (Agency $agency): int => $agency->id)->values()->all(), $today);

        $rows = [];
        $lowest = null;

        foreach ($agencies as $agency) {
            $amount = $prices[$agency->id] ?? null;

            if ($amount !== null) {
                $rows[] = ['agency' => self::presentAgency($agency), 'amount' => $amount];
                $lowest = $lowest === null || $amount->isLessThan($lowest) ? $amount : $lowest;
            }
        }

        return $lowest === null || $rows === []
            ? null
            : new CategorySheet($this->present($category, $lowest), CategoryRules::for($category), $rows);
    }

    private static function presentAgency(Agency $agency): CatalogueAgency
    {
        return new CatalogueAgency($agency->code, $agency->name, $agency->city, $agency->phone);
    }

    /**
     * @param  list<CatalogueAgency>  $agencies
     */
    private static function withCode(array $agencies, ?string $code): ?CatalogueAgency
    {
        foreach ($agencies as $agency) {
            if ($code !== null && strcasecmp($agency->code, $code) === 0) {
                return $agency;
            }
        }

        return null;
    }

    /**
     * @return list<CatalogueCategory>
     */
    public function categoriesAt(CatalogueAgency $agency, CarbonImmutable $today): array
    {
        $agencyId = $this->agencyId($agency);

        if ($agencyId === null) {
            return [];
        }

        $categories = $this->presentableCategories($agencyId);
        $prices = $this->prices->forCategories($categories->pluck('id')->all(), $agencyId, $today);

        $result = [];

        foreach ($categories as $category) {
            if (isset($prices[$category->id])) {
                $result[] = $this->present($category, $prices[$category->id]);
            }
        }

        return $result;
    }

    /**
     * Codes des catégories qui ont une page (plan du site, lot S6) : présentées dans au moins une agence.
     *
     * @return list<string>
     */
    public function categoryCodes(CarbonImmutable $today): array
    {
        $codes = [];

        foreach ($this->agencies() as $agency) {
            foreach ($this->categoriesAt($agency, $today) as $category) {
                $codes[$category->code] = $category->code;
            }
        }

        return array_values($codes);
    }

    /**
     * Catégories qui ont une page (comme category()) : actives, avec un véhicule au parc dans
     * une agence active qui en donne un prix ; prix « dès » le plus bas de ces agences, dans
     * l'ordre d'affichage. Nombre de requêtes fixe (pied de page du site, lot R1).
     *
     * @return list<CatalogueCategory>
     */
    public function categoriesWithPage(CarbonImmutable $today): array
    {
        $result = [];

        foreach ($this->offeredPrices($today) as ['category' => $category, 'prices' => $prices]) {
            if ($prices !== []) {
                $result[] = $this->present($category, self::lowestOf($prices));
            }
        }

        return $result;
    }

    /**
     * Tableau des tarifs (lot R4) : agences actives par nom, et pour chaque catégorie qui a une
     * page, son prix « dès » dans chaque agence où elle a un véhicule au parc et une grille ;
     * agence absente de la ligne = catégorie non proposée. Mêmes prix que les pages du site et
     * que le devis, dont il est le plus bas prix journalier (StartingPrice). Nombre de requêtes fixe.
     *
     * @return array{agencies: list<CatalogueAgency>, rows: list<array{category: CatalogueCategory, prices: array<string, Money>}>}
     */
    public function priceTable(CarbonImmutable $today): array
    {
        $agencies = Agency::query()->where('is_active', true)->orderBy('name')->get();
        $codes = $agencies->mapWithKeys(fn (Agency $agency): array => [$agency->id => $agency->code])->all();
        $rows = [];

        foreach ($this->offeredPrices($today, $agencies->modelKeys()) as ['category' => $category, 'prices' => $prices]) {
            if ($prices === []) {
                continue;
            }

            $byCode = [];
            foreach ($prices as $agencyId => $amount) {
                $byCode[$codes[$agencyId]] = $amount;
            }

            $rows[] = ['category' => $this->present($category, self::lowestOf($prices)), 'prices' => $byCode];
        }

        return ['agencies' => $agencies->map(self::presentAgency(...))->values()->all(), 'rows' => $rows];
    }

    /**
     * @param  non-empty-array<int, Money>  $prices
     */
    private static function lowestOf(array $prices): Money
    {
        $lowest = reset($prices);

        foreach ($prices as $amount) {
            $lowest = $amount->isLessThan($lowest) ? $amount : $lowest;
        }

        return $lowest;
    }

    /**
     * Catégories actives qui ont un véhicule au parc dans une agence active, dans l'ordre
     * d'affichage, avec le prix « dès » de chacune de ces agences qui en a une grille.
     * Lecture de la flotte sans portée d'agence : seuls des identifiants sortent de la requête.
     *
     * @param  list<int>|null  $activeAgencyIds
     * @return list<array{category: VehicleCategory, prices: array<int, Money>}>
     */
    private function offeredPrices(CarbonImmutable $today, ?array $activeAgencyIds = null): array
    {
        $activeAgencyIds ??= Agency::query()->where('is_active', true)->pluck('id')->map(fn (mixed $id): int => (int) $id)->all();
        $activeAgencyIds = array_map(intval(...), $activeAgencyIds);

        $pairs = Vehicle::query()
            ->withoutGlobalScope(AgencyScope::class)
            ->whereIn('current_agency_id', $activeAgencyIds)
            ->where('status', '!=', VehicleStatus::Retired->value)
            ->distinct()
            ->get(['vehicle_category_id', 'current_agency_id']);

        $agenciesByCategory = [];
        foreach ($pairs as $pair) {
            $agenciesByCategory[(int) $pair->vehicle_category_id][] = (int) $pair->current_agency_id;
        }

        $categories = VehicleCategory::query()
            ->whereIn('id', array_keys($agenciesByCategory))
            ->where('is_active', true)
            ->orderBy('sort_order')
            ->orderBy('name')
            ->get();
        $prices = $this->prices->forCategoriesAndAgencies($categories->pluck('id')->all(), $activeAgencyIds, $today);

        $result = [];
        foreach ($categories as $category) {
            $offered = [];

            foreach ($agenciesByCategory[$category->id] as $agencyId) {
                if (isset($prices[$category->id][$agencyId])) {
                    $offered[$agencyId] = $prices[$category->id][$agencyId];
                }
            }

            $result[] = ['category' => $category, 'prices' => $offered];
        }

        return $result;
    }

    /**
     * Catégories proches (page d'une catégorie, lot R3) : au plus trois catégories qui ont une
     * page, les plus voisines dans l'ordre d'affichage du siège, rendues dans cet ordre.
     *
     * @return list<CatalogueCategory>
     */
    public function relatedCategories(CatalogueCategory $category, CarbonImmutable $today, int $limit = 3): array
    {
        $all = $this->categoriesWithPage($today);
        $position = array_search($category->code, array_map(fn (CatalogueCategory $item): string => $item->code, $all), true);
        $position = $position === false ? 0 : $position;

        $others = array_filter($all, fn (CatalogueCategory $item): bool => $item->code !== $category->code);
        uksort($others, fn (int $a, int $b): int => [abs($a - $position), $a] <=> [abs($b - $position), $b]);
        $nearest = array_slice($others, 0, $limit, true);
        ksort($nearest);

        return array_values($nearest);
    }

    /**
     * Identifiant interne d'une agence active (usage du domaine seulement).
     */
    public function agencyId(CatalogueAgency $agency): ?int
    {
        $id = Agency::query()->where('is_active', true)->where('code', $agency->code)->value('id');

        return $id === null ? null : (int) $id;
    }

    /**
     * Catégories actives qui ont au moins un véhicule localisé dans l'agence et encore au
     * parc, dans l'ordre d'affichage (usage du domaine seulement : modèles internes).
     *
     * @return Collection<int, VehicleCategory>
     */
    public function presentableCategories(int $agencyId): Collection
    {
        // Lecture de la flotte sans portée d'agence : un visiteur n'est pas un utilisateur,
        // et seuls les identifiants de catégorie sortent de cette requête.
        $categoryIds = Vehicle::query()
            ->withoutGlobalScope(AgencyScope::class)
            ->where('current_agency_id', $agencyId)
            ->where('status', '!=', VehicleStatus::Retired->value)
            ->distinct()
            ->pluck('vehicle_category_id')
            ->map(fn (mixed $id): int => (int) $id)
            ->all();

        return VehicleCategory::query()
            ->whereIn('id', $categoryIds)
            ->where('is_active', true)
            ->orderBy('sort_order')
            ->orderBy('name')
            ->get();
    }

    /**
     * Forme publique d'une catégorie, avec le prix journalier affiché.
     */
    public function present(VehicleCategory $category, Money $dailyAmount): CatalogueCategory
    {
        $photo = $category->photo_path !== null && PublicFiles::hasAllowedShape($category->photo_path)
            ? route('public-files.show', ['path' => $category->photo_path], absolute: false)
            : null;

        return new CatalogueCategory(
            code: $category->code,
            name: $category->name,
            exampleModels: $category->example_models,
            equipment: $category->equipment ?? [],
            description: $category->public_description,
            photoUrl: $photo,
            illustration: VehicleIllustration::kind($category->name),
            fromDailyAmount: $dailyAmount,
            seats: $category->seats,
            luggage: $category->luggage,
            doors: $category->doors,
            transmission: $category->transmission,
            fuel: $category->fuel_type,
            airConditioning: $category->air_conditioning,
            badge: $category->public_badge,
            gallery: array_values(array_map(
                fn (array $photo): array => ['url' => route('public-files.show', ['path' => $photo['path']], absolute: false), 'model' => $photo['model']],
                array_filter($category->gallery ?? [], fn (array $photo): bool => PublicFiles::hasAllowedShape($photo['path'])),
            )),
        );
    }
}
