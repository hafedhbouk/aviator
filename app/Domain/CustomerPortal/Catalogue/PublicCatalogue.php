<?php

declare(strict_types=1);

namespace App\Domain\CustomerPortal\Catalogue;

use App\Domain\Pricing\StartingPrice;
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
            ->map(fn (Agency $agency): CatalogueAgency => new CatalogueAgency($agency->code, $agency->name, $agency->city, $agency->phone))
            ->values()
            ->all();
    }

    /**
     * Agence demandée par son code (casse ignorée), sinon la première agence active.
     */
    public function agency(?string $code): ?CatalogueAgency
    {
        $agencies = $this->agencies();

        foreach ($agencies as $agency) {
            if ($code !== null && strcasecmp($agency->code, $code) === 0) {
                return $agency;
            }
        }

        return $agencies[0] ?? null;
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
        );
    }
}
