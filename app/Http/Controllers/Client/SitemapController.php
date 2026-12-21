<?php

declare(strict_types=1);

namespace App\Http\Controllers\Client;

use App\Domain\CustomerPortal\Catalogue\PublicCatalogue;
use App\Domain\CustomerPortal\Pages\PublicPages;
use App\Domain\Site\PublicSite;
use App\Http\Client\SearchIndexing;
use Carbon\CarbonImmutable;
use Illuminate\Http\Response;
use XMLWriter;

/**
 * Plan du site pour les moteurs de recherche (D130, lot S6) : seulement des pages qui répondent
 * et que SearchIndexing autorise. Site fermé ou adresse non indexable : 404.
 */
class SitemapController
{
    public function __construct(
        private readonly SearchIndexing $indexing,
        private readonly PublicSite $site,
        private readonly PublicCatalogue $catalogue,
        private readonly PublicPages $pages,
    ) {}

    public function __invoke(): Response
    {
        abort_unless($this->indexing->siteIsIndexable(), 404);

        $xml = new XMLWriter;
        $xml->openMemory();
        $xml->startDocument('1.0', 'UTF-8');
        $xml->startElement('urlset');
        $xml->writeAttribute('xmlns', 'http://www.sitemaps.org/schemas/sitemap/0.9');

        foreach ($this->urls() as $url) {
            $xml->startElement('url');
            $xml->writeElement('loc', $url);
            $xml->endElement();
        }

        $xml->endElement();
        $xml->endDocument();

        return response($xml->outputMemory(), 200, ['Content-Type' => 'application/xml; charset=UTF-8']);
    }

    /**
     * @return list<string>
     */
    private function urls(): array
    {
        $urls = [route('client.home'), route('client.vehicles'), route('client.prices'), route('client.agencies'), route('client.contact')];

        foreach ($this->catalogue->agencies() as $agency) {
            $urls[] = route('client.agency', ['code' => $agency->code]);
        }

        foreach ($this->catalogue->categoryCodes(CarbonImmutable::today()) as $code) {
            $urls[] = route('client.category', ['code' => $code]);
        }

        foreach ($this->site->publishedPages() as $page) {
            if ($page->publicRoute() !== null) {
                $urls[] = route($page->publicRoute());
            }
        }

        foreach (['client.terms' => PublicPages::TERMS, 'client.privacy' => PublicPages::PRIVACY] as $route => $text) {
            if ($this->pages->legalText($text) !== null) {
                $urls[] = route($route);
            }
        }

        return $urls;
    }
}
