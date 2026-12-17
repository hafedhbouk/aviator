<?php

declare(strict_types=1);

namespace App\Http\Controllers\Client;

use App\Domain\CustomerPortal\Catalogue\PublicCatalogue;
use App\Domain\CustomerPortal\Pages\PublicPages;
use App\Domain\Site\PublicSite;
use App\Enums\SitePageKey;
use App\Http\Client\ClientNavigation;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\View\View;

/**
 * Pages du site public (avenant D122) : une page par catégorie et par agence (lot S3), désignées
 * par leur code, et les pages de présentation publiées (lot S4). Site fermé, code inconnu,
 * catégorie ou agence inactive, page non publiée : 404, sans distinction.
 * Espace client fermé (D126) : le téléphone de l'agence remplace « Réserver ».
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

        return view('client.pages.site', ['content' => $content, 'collapsible' => $page === SitePageKey::Faq]);
    }

    public function category(string $code): View
    {
        $sheet = $this->site->isOpen() ? $this->catalogue->category($code, CarbonImmutable::today()) : null;

        abort_if($sheet === null, 404);

        return view('client.pages.category', ['sheet' => $sheet, 'bookable' => ClientNavigation::areaIsOpen()]);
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
