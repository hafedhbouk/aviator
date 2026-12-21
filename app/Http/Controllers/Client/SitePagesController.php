<?php

declare(strict_types=1);

namespace App\Http\Controllers\Client;

use App\Domain\CustomerPortal\Catalogue\CatalogueFilter;
use App\Domain\CustomerPortal\Catalogue\PublicCatalogue;
use App\Domain\CustomerPortal\Pages\PublicPages;
use App\Domain\Site\PublicSite;
use App\Enums\SitePageKey;
use App\Http\Client\ClientNavigation;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\View\View;
use Illuminate\Http\Request;

/**
 * Pages du site public (avenant D122) : une page par catégorie et par agence (lot S3), désignées
 * par leur code, et les pages de présentation publiées (lot S4). Site fermé, code inconnu,
 * catégorie ou agence inactive, page non publiée : 404, sans distinction.
 * Espace client fermé (D126) : le téléphone de l'agence remplace « Réserver ».
 *
 * Refonte (lot R3, D133) : « Nos véhicules » liste les catégories d'une agence (la première
 * agence active par défaut) avec les filtres et le tri de CatalogueFilter, côté serveur ; la page
 * d'une catégorie ajoute sa galerie, ses caractéristiques et les catégories proches.
 * Tarifs (lot R4) : tableau des prix « dès » par catégorie et par agence.
 * Services et agence (lot R5) : cartes de services avec « Demander un devis », page d'agence en
 * pleine largeur.
 */
class SitePagesController
{
    public function __construct(
        private readonly PublicSite $site,
        private readonly PublicCatalogue $catalogue,
        private readonly PublicPages $pages,
    ) {}

    public function page(string $key): View
    {
        $page = SitePageKey::from($key);
        $content = $this->site->page($page);

        abort_if($content === null, 404);

        if ($page->hasServiceCards()) {
            return view('client.pages.site-services', ['content' => $content]);
        }

        return view('client.pages.site', ['content' => $content, 'collapsible' => $page === SitePageKey::Faq]);
    }

    public function vehicles(Request $request): View
    {
        abort_unless($this->site->isOpen(), 404);

        $code = $request->query('agence');
        $agency = $this->catalogue->agency(is_string($code) ? $code : null);
        $categories = $agency === null ? [] : $this->catalogue->categoriesAt($agency, CarbonImmutable::today());
        $filter = CatalogueFilter::fromQuery($request->query());

        return view('client.pages.vehicles', [
            'agencies' => $this->catalogue->agencies(),
            'agency' => $agency,
            'categories' => $categories,
            'shown' => $filter->apply($categories),
            'filter' => $filter,
            'bookable' => ClientNavigation::areaIsOpen(),
        ]);
    }

    /**
     * Tarifs (lot R4) : prix « dès » de chaque catégorie dans chaque agence, lus dans les grilles.
     */
    public function prices(): View
    {
        abort_unless($this->site->isOpen(), 404);

        return view('client.pages.prices', [
            ...$this->catalogue->priceTable(CarbonImmutable::today()),
            'bookable' => ClientNavigation::areaIsOpen(),
        ]);
    }

    public function category(Request $request, string $code): View
    {
        $today = CarbonImmutable::today();
        $sheet = $this->site->isOpen() ? $this->catalogue->category($code, $today) : null;

        abort_if($sheet === null, 404);

        $photo = $request->query('photo');

        return view('client.pages.category', [
            'sheet' => $sheet,
            'bookable' => ClientNavigation::areaIsOpen(),
            'photo' => is_string($photo) && ctype_digit($photo) && (int) $photo < count($sheet->category->gallery) ? (int) $photo : null,
            'related' => $this->catalogue->relatedCategories($sheet->category, $today),
            'dates' => HomeController::dates($request),
        ]);
    }

    public function agency(string $code): View
    {
        $agency = $this->site->isOpen() ? $this->catalogue->findAgency($code) : null;
        $details = $agency === null ? null : $this->pages->agency($agency->code);

        abort_if($agency === null || $details === null, 404);

        return view('client.pages.agency', [
            'agency' => $details,
            'categories' => $this->catalogue->categoriesAt($agency, CarbonImmutable::today()),
            'bookable' => ClientNavigation::areaIsOpen(),
        ]);
    }
}
